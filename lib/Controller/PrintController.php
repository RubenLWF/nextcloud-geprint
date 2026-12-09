<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 GEWIS
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Geprint\Controller;

use InvalidArgumentException;
use OCA\Geprint\AppInfo\Application;
use OCA\Geprint\Service\GeprintClient;
use OCA\Geprint\Service\GeprintException;
use OCA\Geprint\Service\PrintJob;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IRequest;
use OCP\IUserSession;

class PrintController extends Controller {
	public function __construct(
		IRequest $request,
		private GeprintClient $geprint,
		private IRootFolder $rootFolder,
		private IUserSession $userSession,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Printers available on GEPRINT.
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/v1/printers')]
	public function printers(): JSONResponse {
		try {
			return new JSONResponse($this->geprint->getPrinters());
		} catch (GeprintException $e) {
			return $this->error($e->getMessage(), $e->getStatus());
		}
	}

	/**
	 * Send a PDF of the logged-in user to GEPRINT, which prints it right away.
	 */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/v1/jobs')]
	public function createJob(
		int $fileId = 0,
		string $printer = '',
		int $copies = 1,
		bool $collate = true,
		string $sides = 'two-sided-long-edge',
		string $pages = '',
		int $numberUp = 1,
		string $orientation = 'auto',
	): JSONResponse {
		try {
			$job = new PrintJob($printer, $copies, $collate, $sides, $pages, $numberUp, $orientation);
		} catch (InvalidArgumentException $e) {
			return $this->error($e->getMessage(), Http::STATUS_BAD_REQUEST);
		}

		$uid = $this->userSession->getUser()->getUID();
		$node = $this->rootFolder->getUserFolder($uid)->getFirstNodeById($fileId);
		if ($node === null || !$node->isReadable()) {
			return $this->error('File not found.', Http::STATUS_NOT_FOUND);
		}
		if (!$node instanceof File || $node->getMimetype() !== Application::PDF_MIME) {
			return $this->error('Only PDF files can be printed.', Http::STATUS_BAD_REQUEST);
		}
		$size = $node->getSize();
		if ($size <= 0) {
			return $this->error('This file is empty.', Http::STATUS_BAD_REQUEST);
		}
		if ($size > Application::MAX_SIZE) {
			return $this->error('This file is larger than 32 MiB.', Http::STATUS_BAD_REQUEST);
		}

		try {
			return new JSONResponse(['job' => $this->geprint->submitJob($node, $uid, $job)]);
		} catch (GeprintException $e) {
			return $this->error($e->getMessage(), $e->getStatus());
		}
	}

	private function error(string $message, int $status): JSONResponse {
		return new JSONResponse(['message' => $message], $status);
	}
}
