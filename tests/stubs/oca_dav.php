<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\DAV\CalDAV {
	class CalDavBackend {
		public const PERSONAL_CALENDAR_URI = 'personal';
		public const PERSONAL_CALENDAR_NAME = 'Personal';
		public const CLASSIFICATION_PUBLIC = 0;
		public const CLASSIFICATION_PRIVATE = 1;
		public const CLASSIFICATION_CONFIDENTIAL = 2;

		/**
		 * @return list<array<string, mixed>>
		 */
		public function getCalendarsForUser(string $principalUri): array {
		}
	}
}

namespace OCA\DAV\CalDAV\Sharing {
	class Service {
		public function getUnshares(int $resourceId): array {
		}
	}
}
