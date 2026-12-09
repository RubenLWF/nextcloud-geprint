<!--
 - SPDX-FileCopyrightText: 2026 GEWIS
 - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<NcDialog
		v-model:open="open"
		:name="t('geprint', 'Print {name}', { name })"
		size="large"
		is-form
		:no-close="sending"
		@submit="print">
		<div class="geprint-dialog">
			<PdfPreview v-if="pdfViewer" class="geprint-dialog__preview" :source="source" />

			<div class="geprint-dialog__options">
				<NcNoteCard v-if="error" type="error" :text="error" />

				<NcSelect
					v-model="printer"
					:options="printers"
					:input-label="t('geprint', 'Printer')"
					:loading="loadingPrinters"
					:disabled="sending"
					:clearable="false"
					required />

				<NcInputField
					v-model="copies"
					type="number"
					min="1"
					max="999"
					:label="t('geprint', 'Copies')"
					:disabled="sending"
					required />

				<NcCheckboxRadioSwitch v-model="collate" :disabled="sending">
					{{ t('geprint', 'Collate copies') }}
				</NcCheckboxRadioSwitch>

				<NcSelect
					v-model="sides"
					:options="sidesOptions"
					:input-label="t('geprint', 'Sides')"
					:disabled="sending"
					:clearable="false" />

				<NcTextField
					v-model="pages"
					:label="t('geprint', 'Pages')"
					:placeholder="t('geprint', 'All pages')"
					:helper-text="t('geprint', 'For example 1-3,5')"
					:disabled="sending" />

				<NcSelect
					v-model="numberUp"
					:options="numberUpOptions"
					:input-label="t('geprint', 'Pages per sheet')"
					:disabled="sending"
					:clearable="false" />

				<NcSelect
					v-model="orientation"
					:options="orientationOptions"
					:input-label="t('geprint', 'Orientation')"
					:disabled="sending"
					:clearable="false" />
			</div>
		</div>

		<template #actions>
			<NcButton :disabled="sending" @click="open = false">
				{{ t('geprint', 'Cancel') }}
			</NcButton>
			<NcButton type="submit" variant="primary" :disabled="sending || !printer">
				<template v-if="sending" #icon>
					<NcLoadingIcon />
				</template>
				{{ t('geprint', 'Print') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<script setup>
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcInputField from '@nextcloud/vue/components/NcInputField'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { onMounted, ref, watch } from 'vue'
import PdfPreview from './PdfPreview.vue'

const props = defineProps({
	fileId: {
		type: Number,
		required: true,
	},
	name: {
		type: String,
		required: true,
	},
	/** Absolute, encoded WebDAV URL of the PDF */
	source: {
		type: String,
		required: true,
	},
	pdfViewer: {
		type: Boolean,
		default: false,
	},
})

const emit = defineEmits(['close'])

const sidesOptions = [
	{ id: 'one-sided', label: t('geprint', 'One-sided') },
	{ id: 'two-sided-long-edge', label: t('geprint', 'Two-sided, flip on long edge') },
	{ id: 'two-sided-short-edge', label: t('geprint', 'Two-sided, flip on short edge') },
]
const numberUpOptions = [
	{ id: 1, label: '1' },
	{ id: 2, label: '2' },
	{ id: 4, label: '4' },
]
const orientationOptions = [
	{ id: 'auto', label: t('geprint', 'Automatic') },
	{ id: 'portrait', label: t('geprint', 'Portrait') },
	{ id: 'landscape', label: t('geprint', 'Landscape') },
]

const open = ref(true)
const sending = ref(false)
const error = ref('')
const loadingPrinters = ref(true)
const printers = ref([])
const printer = ref(null)
const copies = ref(1)
const collate = ref(true)
const sides = ref(sidesOptions[1])
const pages = ref('')
const numberUp = ref(numberUpOptions[0])
const orientation = ref(orientationOptions[0])

watch(open, (value) => {
	if (!value) {
		emit('close')
	}
})

onMounted(async () => {
	try {
		const { data } = await axios.get(generateUrl('/apps/geprint/api/v1/printers'))
		printers.value = data.printers
		printer.value = data.default ?? data.printers[0] ?? null
		if (printers.value.length === 0) {
			error.value = t('geprint', 'GEPRINT has no printers available.')
		}
	} catch (e) {
		error.value = e.response?.data?.message ?? t('geprint', 'Could not load the printers.')
	} finally {
		loadingPrinters.value = false
	}
})

/**
 * Send the file to GEPRINT; closes the dialog when the job was accepted.
 */
async function print() {
	sending.value = true
	error.value = ''
	try {
		const { data } = await axios.post(generateUrl('/apps/geprint/api/v1/jobs'), {
			fileId: props.fileId,
			printer: printer.value,
			copies: Number(copies.value),
			collate: collate.value,
			sides: sides.value.id,
			pages: pages.value,
			numberUp: numberUp.value.id,
			orientation: orientation.value.id,
		})
		// lp answers e.g. "request id is PSGEWIS1-42 (1 file(s))"
		const jobId = data.job.match(/request id is (\S+)/)?.[1] ?? data.job
		showSuccess(t('geprint', 'Sent to the printer (job {job})', { job: jobId }))
		open.value = false
	} catch (e) {
		const message = e.response?.data?.message
		if (message) {
			error.value = message
		} else {
			showError(t('geprint', 'Could not send the file to GEPRINT'))
		}
	} finally {
		sending.value = false
	}
}
</script>

<style scoped>
.geprint-dialog {
	display: flex;
	gap: calc(4 * var(--default-grid-baseline));
	min-height: min(70vh, 720px);
}

.geprint-dialog__preview {
	flex: 1 1 auto;
	min-height: min(70vh, 720px);
}

.geprint-dialog__options {
	display: flex;
	flex: 0 0 300px;
	flex-direction: column;
	gap: calc(2 * var(--default-grid-baseline));
}

@media (max-width: 720px) {
	.geprint-dialog {
		flex-direction: column;
	}

	.geprint-dialog__options {
		flex-basis: auto;
	}
}
</style>
