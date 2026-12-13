<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 GEWIS
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Geprint\Service;

use InvalidArgumentException;

/**
 * Validated print job options, with the same rules GEPRINT applies.
 */
final class PrintJob {
	public const SIDES = ['one-sided', 'two-sided-long-edge', 'two-sided-short-edge'];
	public const NUMBER_UP = [1, 2, 4];
	public const ORIENTATIONS = ['auto', 'portrait', 'landscape'];
	private const MAX_PAGE_RANGES = 32;

	public readonly string $pages;

	/**
	 * @param string $pages empty for all pages, else `N` or `N-M` ranges separated by commas
	 * @throws InvalidArgumentException with a user-facing message
	 */
	public function __construct(
		public readonly string $printer,
		public readonly int $copies,
		public readonly bool $collate,
		public readonly string $sides,
		string $pages,
		public readonly int $numberUp,
		public readonly string $orientation,
	) {
		if (preg_match('/^[A-Za-z0-9_.-]{1,127}$/', $printer) !== 1) {
			throw new InvalidArgumentException('Choose a printer.');
		}
		if ($copies < 1 || $copies > 999) {
			throw new InvalidArgumentException('Copies must be between 1 and 999.');
		}
		if (!in_array($sides, self::SIDES, true)) {
			throw new InvalidArgumentException('Invalid sides option.');
		}
		$this->pages = preg_replace('/\s+/', '', $pages);
		if (!self::isValidPages($this->pages)) {
			throw new InvalidArgumentException('Pages must be empty (all pages) or ranges like "1-3,5".');
		}
		if (!in_array($numberUp, self::NUMBER_UP, true)) {
			throw new InvalidArgumentException('Pages per sheet must be 1, 2 or 4.');
		}
		if (!in_array($orientation, self::ORIENTATIONS, true)) {
			throw new InvalidArgumentException('Invalid orientation.');
		}
	}

	/**
	 * Query parameters for GEPRINT's `/api/print_file`; it requires all of them.
	 *
	 * @return array<string, string>
	 */
	public function toQuery(string $title): array {
		return [
			'printer' => $this->printer,
			'filename' => $title,
			'copies' => (string)$this->copies,
			'collate' => $this->collate ? 'true' : 'false',
			'sides' => $this->sides,
			'pages' => $this->pages,
			'number_up' => (string)$this->numberUp,
			'orientation' => $this->orientation,
		];
	}

	private static function isValidPages(string $pages): bool {
		if ($pages === '') {
			return true;
		}
		$ranges = explode(',', $pages);
		if (count($ranges) > self::MAX_PAGE_RANGES) {
			return false;
		}
		foreach ($ranges as $range) {
			if (preg_match('/^([1-9][0-9]{0,4})(?:-([1-9][0-9]{0,4}))?$/', $range, $matches) !== 1) {
				return false;
			}
			if (isset($matches[2]) && (int)$matches[1] > (int)$matches[2]) {
				return false;
			}
		}
		return true;
	}
}
