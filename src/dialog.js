/**
 * SPDX-FileCopyrightText: 2026 GEWIS
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { spawnDialog } from '@nextcloud/vue/functions/dialog'
import PrintDialog from './components/PrintDialog.vue'

/**
 * Show the print dialog for a PDF; resolves once it is closed.
 *
 * @param {import('@nextcloud/files').INode} node The PDF to print
 * @param {boolean} pdfViewer Whether files_pdfviewer is available for the preview
 */
export async function openPrintDialog(node, pdfViewer) {
	await spawnDialog(PrintDialog, {
		fileId: node.fileid,
		name: node.basename,
		source: node.encodedSource,
		pdfViewer,
	})
}
