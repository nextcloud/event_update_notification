<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\EventUpdateNotification\Settings;

use OCA\DAV\CalDAV\CalDavBackend;
use OCP\Config\IUserConfig;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Settings\DeclarativeSettingsTypes;
use OCP\Settings\IDeclarativeSettingsFormWithHandlers;

class Personal implements IDeclarativeSettingsFormWithHandlers {
	public const APP_ID = 'event_update_notification';
	public const CONFIG_ENABLED = 'notifications_enabled';
	/** Only muted calendars are stored, so calendars the user gets access to later notify by default */
	public const CONFIG_MUTED_CALENDARS = 'muted_calendars';

	protected const FIELD_ENABLED = 'notifications_enabled';
	protected const FIELD_CALENDARS = 'calendars';

	public function __construct(
		protected IL10N $l,
		protected IUserSession $userSession,
		protected IUserConfig $userConfig,
		protected CalDavBackend $calDavBackend,
	) {
	}

	#[\Override]
	public function getSchema(): array {
		$options = [];
		$user = $this->userSession->getUser();
		if ($user !== null) {
			foreach ($this->getCalendars($user) as $id => $name) {
				$options[] = ['name' => $name, 'value' => (string)$id];
			}
		}

		return [
			'id' => self::APP_ID,
			'priority' => 50,
			'section_type' => DeclarativeSettingsTypes::SECTION_TYPE_PERSONAL,
			'section_id' => 'notifications',
			'storage_type' => DeclarativeSettingsTypes::STORAGE_TYPE_EXTERNAL,
			'title' => $this->l->t('Calendar event updates'),
			'description' => $this->l->t('Notifications about events that other people add, change or delete in calendars you have access to.'),
			'fields' => [
				[
					'id' => self::FIELD_ENABLED,
					'title' => $this->l->t('Notify me about calendar event updates'),
					'type' => DeclarativeSettingsTypes::CHECKBOX,
					'default' => true,
				],
				[
					'id' => self::FIELD_CALENDARS,
					'title' => $this->l->t('Calendars'),
					'description' => $this->l->t('You are notified about event updates in the selected calendars.'),
					'type' => DeclarativeSettingsTypes::MULTI_CHECKBOX,
					'default' => '',
					'options' => $options,
				],
			],
		];
	}

	#[\Override]
	public function getValue(string $fieldId, IUser $user): mixed {
		$userId = $user->getUID();
		if ($fieldId === self::FIELD_ENABLED) {
			return $this->userConfig->getValueBool($userId, self::APP_ID, self::CONFIG_ENABLED, true);
		}

		if ($fieldId === self::FIELD_CALENDARS) {
			$muted = $this->userConfig->getValueArray($userId, self::APP_ID, self::CONFIG_MUTED_CALENDARS);
			$calendars = [];
			foreach ($this->getCalendars($user) as $id => $name) {
				$calendars[$id] = !in_array((string)$id, $muted, true);
			}
			return json_encode($calendars, JSON_FORCE_OBJECT);
		}

		throw new \InvalidArgumentException('Unknown field');
	}

	#[\Override]
	public function setValue(string $fieldId, mixed $value, IUser $user): void {
		$userId = $user->getUID();
		if ($fieldId === self::FIELD_ENABLED) {
			$this->userConfig->setValueBool($userId, self::APP_ID, self::CONFIG_ENABLED, filter_var($value, FILTER_VALIDATE_BOOLEAN));
			return;
		}

		if ($fieldId === self::FIELD_CALENDARS) {
			$selected = is_string($value) ? json_decode($value, true) : $value;
			if (!is_array($selected)) {
				throw new \InvalidArgumentException('Invalid calendar selection');
			}

			$muted = [];
			foreach ($this->getCalendars($user) as $id => $name) {
				if (($selected[$id] ?? true) === false) {
					$muted[] = (string)$id;
				}
			}
			$this->userConfig->setValueArray($userId, self::APP_ID, self::CONFIG_MUTED_CALENDARS, $muted);
			return;
		}

		throw new \InvalidArgumentException('Unknown field');
	}

	/**
	 * @return array<int, string> Display names of the own and shared calendars of the user by calendar id
	 */
	protected function getCalendars(IUser $user): array {
		$calendars = [];
		foreach ($this->calDavBackend->getCalendarsForUser('principals/users/' . $user->getUID()) as $calendar) {
			$name = (string)($calendar['{DAV:}displayname'] ?? $calendar['uri']);
			if ($calendar['uri'] === CalDavBackend::PERSONAL_CALENDAR_URI
				&& $name === CalDavBackend::PERSONAL_CALENDAR_NAME) {
				$name = $this->l->t('Personal');
			}
			$calendars[(int)$calendar['id']] = $name;
		}
		return $calendars;
	}
}
