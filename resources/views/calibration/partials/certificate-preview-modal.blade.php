<template x-teleport="body">
    <div x-show="certificatePreview" x-transition.opacity class="kal-modal-backdrop" style="display:none" role="dialog" aria-modal="true" aria-labelledby="kal-certificate-preview-title" @click.self="closeCertificatePreview()" @keydown.escape.window="closeCertificatePreview()">
        <section class="kal-modal-panel kal-certificate-preview-panel">
            <header class="sticky top-0 z-10 flex items-start justify-between gap-4 border-b border-gray-100 bg-white px-5 py-4 dark:border-gray-800 dark:bg-gray-900 sm:px-6">
                <div>
                    <h2 id="kal-certificate-preview-title" class="text-lg font-semibold text-gray-800 dark:text-white/90">Preview Sertifikat</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400" x-text="certificatePreview?.date ? `Tanggal kalibrasi ${certificatePreview.date}` : 'Dokumen sertifikat kalibrasi'"></p>
                </div>
                <button type="button" class="kal-modal-close" aria-label="Tutup preview" @click="closeCertificatePreview()"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m7 7 10 10M17 7 7 17" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></button>
            </header>
            <div class="kal-certificate-preview-content">
                <template x-if="certificatePreview?.type === 'image'">
                    <img :src="certificatePreview.url" alt="Preview sertifikat kalibrasi" class="kal-certificate-preview-image">
                </template>
                <template x-if="certificatePreview?.type === 'pdf'">
                    <iframe :src="certificatePreview.url" title="Preview PDF sertifikat" class="kal-certificate-preview-pdf"></iframe>
                </template>
                <template x-if="certificatePreview && !['image', 'pdf'].includes(certificatePreview.type)">
                    <p class="text-sm text-gray-500 dark:text-gray-400">Pratinjau untuk format dokumen ini tidak tersedia.</p>
                </template>
            </div>
        </section>
    </div>
</template>
