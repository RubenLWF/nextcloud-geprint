<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 GEWIS
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Geprint\Service;

use Exception;
use JsonException;
use OCA\Geprint\AppInfo\Application;
use OCP\AppFramework\Http;
use OCP\AppFramework\Services\IAppConfig;
use OCP\Files\File;
use OCP\Files\NotPermittedException;
use OCP\Http\Client\IClientService;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;

/**
 * Client for GEPRINT's server functions (`/api/printers`, `/api/print_file`). GEPRINT has no
 * authentication of its own; access to it is restricted in front of it.
 */
class GeprintClient {
	private const CONNECT_TIMEOUT = 5;
	private const PRINTERS_TIMEOUT = 15;
	// Covers streaming a 32 MiB file and GEPRINT submitting it to CUPS.
	private const JOB_TIMEOUT = 120;

	public function __construct(
		private IClientService $clientService,
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @return array{printers: list<string>, default: ?string}
	 * @throws GeprintException
	 */
	public function getPrinters(): array {
		$printers = $this->request('GET', '/api/printers', ['timeout' => self::PRINTERS_TIMEOUT]);
		$default = $this->request('GET', '/api/printers/default', ['timeout' => self::PRINTERS_TIMEOUT]);

		if (!is_array($printers) || !array_is_list($printers)
			|| count(array_filter($printers, 'is_string')) !== count($printers)
			|| ($default !== null && !is_string($default))) {
			$this->logger->warning('geprint: unexpected printers response from GEPRINT');
			throw new GeprintException('GEPRINT sent an invalid response.', Http::STATUS_BAD_GATEWAY);
		}
		return ['printers' => $printers, 'default' => $default];
	}

	/**
	 * Stream the file to GEPRINT, which prints it right away.
	 *
	 * @return string GEPRINT's job description (lp output)
	 * @throws GeprintException
	 */
	public function submitJob(File $file, PrintJob $job): string {
		try {
			$handle = $file->fopen('rb');
		} catch (LockedException) {
			throw new GeprintException('The file is locked.', Http::STATUS_LOCKED);
		} catch (NotPermittedException) {
			$handle = false;
		}
		if ($handle === false) {
			throw new GeprintException('Could not read the file.', Http::STATUS_NOT_FOUND);
		}

		$output = $this->request('POST', '/api/print_file', [
			'query' => $job->toQuery($file->getName()),
			'headers' => [
				'Content-Type' => Application::PDF_MIME,
				'Content-Length' => (string)$file->getSize(),
			],
			'body' => $handle,
			'timeout' => self::JOB_TIMEOUT,
		]);

		if (!is_string($output)) {
			$this->logger->warning('geprint: unexpected job response from GEPRINT');
			throw new GeprintException('GEPRINT sent an invalid response.', Http::STATUS_BAD_GATEWAY);
		}
		return $output;
	}

	/**
	 * @return mixed the decoded JSON body of a 200 response
	 * @throws GeprintException
	 */
	private function request(string $method, string $path, array $options): mixed {
		$url = rtrim($this->appConfig->getAppValueString('geprint_url', 'https://print.gewis.nl'), '/') . $path;

		$options['headers']['Accept'] = 'application/json';
		$options['connect_timeout'] = self::CONNECT_TIMEOUT;
		$options['allow_redirects'] = false;
		$options['http_errors'] = false;
		// GEPRINT is reached on a private address that the pod resolves through /etc/hosts. This skips
		// both the local-address block and DNS pinning (which would resolve through DNS, not /etc/hosts).
		$options['nextcloud']['allow_local_address'] = true;

		try {
			$response = $this->clientService->newClient()->request($method, $url, $options);
		} catch (Exception $e) {
			$this->logger->warning('geprint: GEPRINT is unreachable', ['exception' => $e]);
			throw new GeprintException('GEPRINT is unreachable.', Http::STATUS_BAD_GATEWAY);
		}

		$status = $response->getStatusCode();
		$body = (string)$response->getBody();
		if ($status === Http::STATUS_OK) {
			try {
				return json_decode($body, true, flags: JSON_THROW_ON_ERROR);
			} catch (JsonException) {
				$this->logger->warning('geprint: GEPRINT answered {path} with invalid JSON', ['path' => $path]);
				throw new GeprintException('GEPRINT sent an invalid response.', Http::STATUS_BAD_GATEWAY);
			}
		}

		// Errors raised by a server function are `{"data": {"ServerError": {"message": ...}}, ...}` with
		// status 500, including invalid options; that message is meant for the user. Requests Dioxus
		// rejects before the function runs are `{"error": ...}`.
		$data = json_decode($body, true);
		$error = $data['data']['ServerError']['message'] ?? $data['error'] ?? null;
		$error = is_string($error) ? $error : null;
		$this->logger->warning('geprint: GEPRINT answered {status}: {error}', ['status' => $status, 'error' => $error ?? '']);
		throw new GeprintException($error ?? 'GEPRINT could not handle the request.', Http::STATUS_BAD_GATEWAY);
	}
}
