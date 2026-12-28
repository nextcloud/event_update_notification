<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\EventUpdateNotification\Tests\Integration\Contexts;

use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Hook\AfterScenario;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use GuzzleHttp\Client;
use Psr\Http\Message\ResponseInterface;

class FeatureContext implements Context {
	/** Strong enough to also pass the password policy of development instances */
	protected const PASSWORD = 'vF7#kq2!Lm9zRw4x';

	protected string $baseUrl;
	protected Client $client;
	/** @var string[] */
	protected array $createdUsers = [];
	/** @var string[] */
	protected array $createdGroups = [];
	/** @var array<string, array{id: string, owner: string}> */
	protected array $createdTeams = [];

	public function __construct() {
		$this->baseUrl = getenv('TEST_SERVER_URL');
		$this->client = new Client(['http_errors' => false]);
	}

	#[Given('/^user "([^"]*)" exists$/')]
	public function createUser(string $user): void {
		$response = $this->sendOcs('admin', 'POST', '/cloud/users', [
			'userid' => $user,
			'password' => self::PASSWORD,
		]);
		$this->assertStatus($response, 200);
		$this->createdUsers[] = $user;
	}

	#[Given('/^user "([^"]*)" is member of group "([^"]*)"$/')]
	public function addUserToGroup(string $user, string $group): void {
		if (!in_array($group, $this->createdGroups, true)) {
			$response = $this->sendOcs('admin', 'POST', '/cloud/groups', ['groupid' => $group]);
			$this->assertStatus($response, 200);
			$this->createdGroups[] = $group;
		}

		$response = $this->sendOcs('admin', 'POST', '/cloud/users/' . $user . '/groups', ['groupid' => $group]);
		$this->assertStatus($response, 200);
	}

	#[Given('/^user "([^"]*)" creates team "([^"]*)"$/')]
	public function createTeam(string $user, string $team): void {
		$response = $this->sendOcs($user, 'POST', '/apps/circles/circles', ['name' => $team]);
		$this->assertStatus($response, 200);
		$this->createdTeams[$team] = [
			'id' => json_decode((string)$response->getBody(), true)['ocs']['data']['id'],
			'owner' => $user,
		];
	}

	#[Given('/^user "([^"]*)" is member of team "([^"]*)"$/')]
	public function addUserToTeam(string $user, string $team): void {
		$response = $this->sendOcs($this->createdTeams[$team]['owner'], 'POST', '/apps/circles/circles/' . $this->createdTeams[$team]['id'] . '/members', [
			'userId' => $user,
			// \OCA\Circles\Model\Member::TYPE_USER
			'type' => 1,
		]);
		$this->assertStatus($response, 200);
	}

	#[AfterScenario]
	public function cleanUp(): void {
		foreach ($this->createdTeams as $team) {
			$this->sendOcs($team['owner'], 'DELETE', '/apps/circles/circles/' . $team['id']);
		}
		foreach ($this->createdUsers as $user) {
			$this->sendOcs('admin', 'DELETE', '/cloud/users/' . $user);
		}
		foreach ($this->createdGroups as $group) {
			$this->sendOcs('admin', 'DELETE', '/cloud/groups/' . $group);
		}
		$this->createdUsers = $this->createdGroups = $this->createdTeams = [];
	}

	#[Given('/^user "([^"]*)" creates calendar "([^"]*)"$/')]
	public function createCalendar(string $user, string $calendar): void {
		$response = $this->sendDav($user, 'MKCALENDAR', $user . '/' . $calendar,
			'<c:mkcalendar xmlns:c="urn:ietf:params:xml:ns:caldav" xmlns:d="DAV:"><d:set><d:prop>'
			. '<d:displayname>' . $calendar . '</d:displayname>'
			. '<c:supported-calendar-component-set><c:comp name="VEVENT"/></c:supported-calendar-component-set>'
			. '</d:prop></d:set></c:mkcalendar>'
		);
		$this->assertStatus($response, 201);
	}

	#[Given('/^user "([^"]*)" shares calendar "([^"]*)" with (user|group|team) "([^"]*)"$/')]
	public function shareCalendar(string $user, string $calendar, string $type, string $sharee): void {
		$principal = match ($type) {
			'team' => 'circles/' . $this->createdTeams[$sharee]['id'],
			default => $type . 's/' . $sharee,
		};
		$response = $this->sendDav($user, 'POST', $user . '/' . $calendar,
			'<o:share xmlns:d="DAV:" xmlns:o="http://owncloud.org/ns"><o:set>'
			. '<d:href>principal:principals/' . $principal . '</d:href><o:read-write/>'
			. '</o:set></o:share>'
		);
		$this->assertStatus($response, 200);
	}

	#[When('/^user "([^"]*)" (?:creates|updates) (upcoming|past|private|confidential) event "([^"]*)" in calendar "([^"]*)" of "([^"]*)"$/')]
	public function writeEvent(string $user, string $kind, string $event, string $calendar, string $owner): void {
		$start = date('Ymd', strtotime($kind === 'past' ? '-1 year' : '+1 year')) . 'T100000Z';
		$class = match ($kind) {
			'private', 'confidential' => strtoupper($kind),
			default => 'PUBLIC',
		};

		$response = $this->sendDav($user, 'PUT', $this->getEventPath($user, $event, $calendar, $owner), implode("\r\n", [
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Nextcloud//event_update_notification integration tests//EN',
			'BEGIN:VEVENT',
			'UID:' . $event,
			'DTSTAMP:' . date('Ymd\THis\Z'),
			'DTSTART:' . $start,
			'DURATION:PT1H',
			'SUMMARY:' . $event,
			'CLASS:' . $class,
			'END:VEVENT',
			'END:VCALENDAR',
			'',
		]));
		$this->assertStatus($response, 201, 204);
	}

	#[When('/^user "([^"]*)" deletes event "([^"]*)" in calendar "([^"]*)" of "([^"]*)"$/')]
	public function deleteEvent(string $user, string $event, string $calendar, string $owner): void {
		$response = $this->sendDav($user, 'DELETE', $this->getEventPath($user, $event, $calendar, $owner));
		$this->assertStatus($response, 204);
	}

	#[Given('/^user "([^"]*)" (enables|disables) event update notifications$/')]
	public function toggleNotifications(string $user, string $action): void {
		$this->saveSetting($user, 'notifications_enabled', $action === 'enables' ? 1 : 0);
	}

	#[Given('/^user "([^"]*)" mutes calendar "([^"]*)"$/')]
	public function muteCalendar(string $user, string $calendar): void {
		$field = $this->getCalendarsField($user);
		$selection = [];
		foreach ($field['options'] as $option) {
			$selection[$option['value']] = $option['name'] !== $calendar;
		}
		if (!in_array(false, $selection, true)) {
			throw new \RuntimeException('Calendar ' . $calendar . ' is not offered in the settings: ' . json_encode($field));
		}
		$this->saveSetting($user, $field['id'], json_encode($selection));
	}

	#[Then('/^user "([^"]*)" has the following calendar settings$/')]
	public function assertCalendarSettings(string $user, TableNode $expected): void {
		$field = $this->getCalendarsField($user);
		$selection = json_decode($field['value'], true);
		$actual = [];
		foreach ($field['options'] as $option) {
			$actual[$option['name']] = $selection[$option['value']] ? 'yes' : 'no';
		}

		foreach ($expected->getHash() as $row) {
			if (($actual[$row['calendar']] ?? null) !== $row['notify']) {
				throw new \RuntimeException('Unexpected calendar settings: ' . json_encode($actual));
			}
		}
	}

	protected function getCalendarsField(string $user): array {
		$response = $this->sendOcs($user, 'GET', '/settings/api/declarative/forms');
		$this->assertStatus($response, 200);

		foreach (json_decode((string)$response->getBody(), true)['ocs']['data'] as $form) {
			if ($form['app'] !== 'event_update_notification') {
				continue;
			}
			foreach ($form['fields'] as $field) {
				if ($field['id'] === 'calendars') {
					return $field;
				}
			}
		}
		throw new \RuntimeException('Calendar settings are missing: ' . $response->getBody());
	}

	protected function saveSetting(string $user, string $field, int|string $value): void {
		$response = $this->sendOcs($user, 'POST', '/settings/api/declarative/value', [
			'app' => 'event_update_notification',
			'formId' => 'event_update_notification',
			'fieldId' => $field,
			'value' => $value,
		]);
		$this->assertStatus($response, 200);
	}

	#[Then('/^user "([^"]*)" has the following notifications$/')]
	#[Then('/^user "([^"]*)" has no notifications$/')]
	public function assertNotifications(string $user, ?TableNode $expected = null): void {
		$response = $this->sendOcs($user, 'GET', '/apps/notifications/api/v2/notifications');
		$this->assertStatus($response, 200);
		$notifications = json_decode((string)$response->getBody(), true)['ocs']['data'];

		$expected = $expected?->getHash() ?? [];
		$actual = array_map(
			static fn (array $notification): array => array_intersect_key($notification, $expected[0] ?? []),
			$notifications,
		);
		// The API returns the newest notification first
		if ($expected != array_reverse($actual)) {
			throw new \RuntimeException('Unexpected notifications: ' . json_encode($notifications, JSON_PRETTY_PRINT));
		}
	}

	/**
	 * Shared calendars are mounted as "<calendar>_shared_by_<owner>" in the home of the sharee
	 */
	protected function getEventPath(string $user, string $event, string $calendar, string $owner): string {
		return $user . '/' . $calendar . ($user === $owner ? '' : '_shared_by_' . $owner) . '/' . $event . '.ics';
	}

	protected function sendDav(string $user, string $verb, string $path, ?string $body = null): ResponseInterface {
		return $this->client->request($verb, $this->baseUrl . 'remote.php/dav/calendars/' . $path, [
			'auth' => [$user, $this->getPassword($user)],
			'headers' => ['Content-Type' => 'application/xml; charset=UTF-8'],
			'body' => $body,
		]);
	}

	protected function sendOcs(string $user, string $verb, string $url, array $body = []): ResponseInterface {
		return $this->client->request($verb, $this->baseUrl . 'ocs/v2.php' . $url, [
			'auth' => [$user, $this->getPassword($user)],
			'headers' => [
				'OCS-APIREQUEST' => 'true',
				'Accept' => 'application/json',
			],
			'form_params' => $body,
		]);
	}

	protected function getPassword(string $user): string {
		return $user === 'admin' ? 'admin' : self::PASSWORD;
	}

	protected function assertStatus(ResponseInterface $response, int ...$expected): void {
		if (!in_array($response->getStatusCode(), $expected, true)) {
			throw new \RuntimeException('Unexpected status code ' . $response->getStatusCode() . ': ' . $response->getBody());
		}
	}
}
