/**
 * SPDX-FileCopyrightText: 2026 GEWIS
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { FileType, Permission, registerFileAction } from '@nextcloud/files'
import { loadState } from '@nextcloud/initial-state'
import { t } from '@nextcloud/l10n'
import printerSvg from '@mdi/svg/svg/printer.svg?raw'

const config = loadState('geprint', 'config', { maxSize: 0, pdfViewer: false })

registerFileAction({
	id: 'geprint-print',
	displayName: () => t('geprint', 'Print'),
	iconSvgInline: () => printerSvg,
	order: 50,

	enabled({ nodes, view }) {
		if (view.id === 'trashbin' || nodes.length !== 1) {
			return false
		}
		const node = nodes[0]
		return node.type === FileType.File
			&& (node.permissions & Permission.READ) !== 0
			&& node.mime === 'application/pdf'
			&& node.size !== undefined
			&& node.size > 0
			&& node.size <= config.maxSize
	},

	async exec({ nodes }) {
		// Loaded on demand to keep the script that runs on every Files page small.
		const { openPrintDialog } = await import('./dialog.js')
		await openPrintDialog(nodes[0], config.pdfViewer)
		return null
	},
})
