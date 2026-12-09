<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 GEWIS
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Geprint\Listener;

use OCA\Files\Event\LoadAdditionalScriptsEvent;
use OCA\Geprint\AppInfo\Application;
use OCP\App\IAppManager;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Util;

/** @template-implements IEventListener<LoadAdditionalScriptsEvent> */
class LoadAdditionalScriptsListener implements IEventListener {
	public function __construct(
		private IInitialState $initialState,
		private IAppManager $appManager,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if (!$event instanceof LoadAdditionalScriptsEvent) {
			return;
		}

		$this->initialState->provideInitialState('config', [
			'maxSize' => Application::MAX_SIZE,
			'pdfViewer' => $this->appManager->isEnabledForUser('files_pdfviewer'),
		]);
		Util::addInitScript(Application::APP_ID, Application::APP_ID . '-main');
	}
}
