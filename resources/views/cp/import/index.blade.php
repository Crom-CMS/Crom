<x-crom::layout :title="__('Import & export')">
    <x-crom::page-header :title="__('Import & export')" :subtitle="__('Bring content in or take a full export. Long jobs run in chunks with a progress bar — no queue worker needed.')" />

    @unless ($zipAvailable)
        <div class="mb-4 rounded border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ $zipMessage }}</div>
    @endunless

    <div class="grid gap-4 md:grid-cols-3">
        <a href="{{ route('crom.import.wordpress') }}" class="card block p-5 hover:border-zinc-400">
            <h2 class="font-semibold">{{ __('WordPress') }}</h2>
            <p class="mt-1 text-sm text-zinc-600">{{ __('WXR XML with dry-run, media, SEO and redirects.') }}</p>
        </a>
        <a href="{{ route('crom.import.csv') }}" class="card block p-5 hover:border-zinc-400">
            <h2 class="font-semibold">{{ __('CSV') }}</h2>
            <p class="mt-1 text-sm text-zinc-600">{{ __('Map columns into a collection or resource.') }}</p>
        </a>
        <div class="card p-5 space-y-3" x-data="cromExportJob()">
            <h2 class="font-semibold">{{ __('Full export / import zip') }}</h2>
            <p class="text-sm text-zinc-600">{{ __('File-format zip of all content (any storage driver).') }}</p>
            <button type="button" class="btn" @click="startExport" :disabled="busy || !{{ $zipAvailable ? 'true' : 'false' }}">{{ __('Export now') }}</button>
            <form method="POST" action="{{ route('crom.import.zip.start') }}" enctype="multipart/form-data" class="space-y-2" @submit.prevent="startZipImport">
                @csrf
                <input type="file" name="zip" accept=".zip" class="input" x-ref="zip">
                <button type="submit" class="btn-secondary" :disabled="busy || !{{ $zipAvailable ? 'true' : 'false' }}">{{ __('Import zip') }}</button>
            </form>
            <div x-show="job" class="text-sm" x-cloak>
                <div class="h-2 overflow-hidden rounded bg-zinc-200"><div class="h-full bg-zinc-800 transition-all" :style="'width:' + (job?.percent || 0) + '%'"></div></div>
                <p class="mt-1" x-text="job?.message || job?.status"></p>
                <a x-show="job?.status === 'completed' && exportId" class="link" :href="'{{ url('/crom/import/export') }}/' + exportId + '/download'">{{ __('Download zip') }}</a>
            </div>
        </div>
    </div>

    <script>
        function cromExportJob() {
            return {
                job: null, busy: false, exportId: null,
                async startExport() {
                    this.busy = true;
                    const res = await fetch(@json(route('crom.import.export.start')), { method: 'POST', headers: { 'X-CSRF-TOKEN': @json(csrf_token()), 'Accept': 'application/json' }});
                    this.job = await res.json();
                    this.exportId = this.job.id;
                    await this.poll();
                },
                async startZipImport() {
                    this.busy = true;
                    const fd = new FormData();
                    fd.append('zip', this.$refs.zip.files[0]);
                    fd.append('_token', @json(csrf_token()));
                    const res = await fetch(@json(route('crom.import.zip.start')), { method: 'POST', body: fd, headers: { 'Accept': 'application/json' }});
                    this.job = await res.json();
                    await this.poll();
                },
                async poll() {
                    while (this.job && !['completed','failed'].includes(this.job.status)) {
                        const res = await fetch(@json(url('/crom/jobs')) + '/' + this.job.id + '/continue', { method: 'POST', headers: { 'X-CSRF-TOKEN': @json(csrf_token()), 'Accept': 'application/zip' in window ? 'application/json' : 'application/json' }});
                        this.job = await res.json();
                    }
                    this.busy = false;
                }
            }
        }
    </script>
</x-crom::layout>
