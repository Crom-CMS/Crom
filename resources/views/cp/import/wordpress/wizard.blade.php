<x-crom::layout :title="__('WordPress import')">
    <x-crom::page-header :title="__('WordPress import')" :subtitle="__('Upload a WXR export. Jobs are chunked and resumable.')">
        <x-slot:actions>
            <a href="{{ route('crom.import.index') }}" class="btn-secondary">{{ __('Back') }}</a>
        </x-slot:actions>
    </x-crom::page-header>

    <div class="card max-w-2xl space-y-4 p-5" x-data="wpWizard()">
        <div>
            <label class="label">{{ __('WXR file') }}</label>
            <input type="file" accept=".xml" class="input" x-ref="wxr" @change="dryRun">
        </div>
        <template x-if="summary">
            <div class="rounded border border-zinc-200 bg-zinc-50 p-3 text-sm space-y-1">
                <p class="font-medium">{{ __('Dry-run summary') }}</p>
                <p x-text="'Posts: ' + summary.posts + ', pages: ' + summary.pages + ', authors: ' + summary.authors + ', attachments: ' + summary.attachments"></p>
                <p x-text="'Categories: ' + summary.categories + ', tags: ' + summary.tags"></p>
                <p x-show="summary.has_wpml || summary.has_polylang" class="text-amber-800">{{ __('Multilingual plugin data detected — see docs/IMPORT.md.') }}</p>
            </div>
        </template>
        <div class="grid gap-3 sm:grid-cols-2">
            <div>
                <label class="label">{{ __('Posts collection') }}</label>
                <input class="input" x-model="posts_collection">
            </div>
            <div>
                <label class="label">{{ __('Pages collection') }}</label>
                <input class="input" x-model="pages_collection">
            </div>
            <div>
                <label class="label">{{ __('Content format') }}</label>
                <select class="input" x-model="content_format">
                    <option value="rich_text">rich_text</option>
                    <option value="markdown">markdown</option>
                </select>
            </div>
            <div>
                <label class="label">{{ __('Uploads path (optional)') }}</label>
                <input class="input" x-model="uploads_path" placeholder="/home/user/wp-content/uploads">
            </div>
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="checkbox" x-model="download_images"> {{ __('Download missing images (opt-in)') }}</label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="checkbox" x-model="dry_run"> {{ __('Dry run only') }}</label>
        <button type="button" class="btn" @click="start" :disabled="!wxrPath || busy">{{ __('Start import') }}</button>
        <div x-show="job" class="text-sm" x-cloak>
            <div class="h-2 overflow-hidden rounded bg-zinc-200"><div class="h-full bg-zinc-800" :style="'width:'+(job?.percent||0)+'%'"></div></div>
            <p class="mt-1" x-text="(job?.percent||0)+'% — '+(job?.message||job?.status)"></p>
            <template x-if="job?.errors?.length"><ul class="mt-2 list-disc pl-5 text-red-700"><template x-for="e in job.errors.slice(0,20)" :key="e.message"><li x-text="(e.row?e.row+': ':'')+e.message"></li></template></ul></template>
        </div>
    </div>
    <script>
        function wpWizard() {
            return {
                summary: null, wxrPath: null, busy: false, job: null,
                posts_collection: 'blog', pages_collection: 'pages', content_format: 'rich_text',
                uploads_path: '', download_images: false, dry_run: false,
                async dryRun() {
                    const fd = new FormData();
                    fd.append('wxr', this.$refs.wxr.files[0]);
                    fd.append('_token', @json(csrf_token()));
                    const res = await fetch(@json(route('crom.import.wordpress.dry-run')), { method: 'POST', body: fd, headers: { 'Accept': 'application/json' }});
                    const data = await res.json();
                    this.summary = data.summary; this.wxrPath = data.path;
                },
                async start() {
                    this.busy = true;
                    const res = await fetch(@json(route('crom.import.wordpress.start')), {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
                        body: JSON.stringify({
                            wxr_path: this.wxrPath, posts_collection: this.posts_collection, pages_collection: this.pages_collection,
                            content_format: this.content_format, uploads_path: this.uploads_path,
                            download_images: this.download_images, dry_run: this.dry_run,
                        }),
                    });
                    this.job = await res.json();
                    while (this.job && !['completed','failed'].includes(this.job.status)) {
                        const c = await fetch(@json(url('/crom/jobs')) + '/' + this.job.id + '/continue', { method: 'POST', headers: { 'X-CSRF-TOKEN': @json(csrf_token()), 'Accept': 'application/json' }});
                        this.job = await c.json();
                    }
                    this.busy = false;
                }
            }
        }
    </script>
</x-crom::layout>
