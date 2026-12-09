<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 GEWIS
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Geprint\Service;

use Exception;

/**
 * A failed GEPRINT call; the message is shown to the user, the status is the one to answer with.
 */
class GeprintException extends Exception {
	public function __construct(
		string $message,
		private int $status,
	) {
		parent::__construct($message);
	}

	public function getStatus(): int {
		return $this->status;
	}
}
