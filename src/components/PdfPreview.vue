<!--
 - SPDX-FileCopyrightText: 2026 GEWIS
 - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<iframe
		ref="iframe"
		class="geprint-preview"
		:src="src"
		:title="t('geprint', 'Preview')" />
</template>

<script setup>
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { onBeforeUnmount, onMounted, useTemplateRef } from 'vue'

const props = defineProps({
	/** Absolute, encoded WebDAV URL of the PDF */
	source: {
		type: String,
		required: true,
	},
})

const iframe = useTemplateRef('iframe')
// Same embedding as files_pdfviewer's own viewer component.
const src = generateUrl('/apps/files_pdfviewer/?file={file}', { file: props.source })

/**
 * pdf.js in the iframe announces itself on the parent document before it starts; this is the moment to
 * configure it with the resource paths files_pdfviewer renders into its page, read-only.
 *
 * @param {CustomEvent} event The webviewerloaded event
 */
function onWebviewerLoaded(event) {
	const viewerWindow = iframe.value?.contentWindow
	if (!viewerWindow || event.detail?.source !== viewerWindow) {
		return
	}
	const head = viewerWindow.document.head
	viewerWindow.PDFViewerApplicationOptions.setAll({
		disablePreferences: true,
		externalLinkTarget: 2, // new window
		workerSrc: head.dataset.workersrc,
		cMapUrl: head.dataset.cmapurl,
		sandboxBundleSrc: head.dataset.sandbox,
		imageResourcesPath: head.dataset.imageresourcespath,
		standardFontDataUrl: head.dataset.standardfontdataurl,
		iccUrl: head.dataset.iccurl,
		wasmUrl: head.dataset.wasmurl,
		enableScripting: false,
		annotationMode: 1, // show annotations, no form editing
		annotationEditorMode: -1, // no annotation editing
	})
}

onMounted(() => document.addEventListener('webviewerloaded', onWebviewerLoaded))
onBeforeUnmount(() => document.removeEventListener('webviewerloaded', onWebviewerLoaded))
</script>

<style scoped>
.geprint-preview {
	width: 100%;
	height: 100%;
	border: none;
	border-radius: var(--border-radius-large);
}
</style>
