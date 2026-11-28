<x-crom::layout :title="__('CSV import')">
    <x-crom::page-header :title="__('CSV import')" :subtitle="__('Map columns, preview rows, then create or update.')">
        <x-slot:actions><a href="{{ route('crom.import.index') }}" class="btn-secondary">{{ __('Back') }}</a></x-slot:actions>
    </x-crom::page-header>

    <div class="card max-w-3xl space-y-4 p-5" x-data="csvWizard()">
        <div class="grid gap-3 sm:grid-cols-2">
            <div>
                <label class="label">{{ __('Target') }}</label>
                <select class="input" x-model="target"><option value="collection">{{ __('Collection') }}</option><option value="resource">{{ __('Resource') }}</option></select>
            </div>
            <div>
                <label class="label">{{ __('Handle') }}</label>
                <input class="input" x-model="handle" list="handles">
                <datalist id="handles">
                    @foreach ($collections as $c)<option value="{{ $c->handle() }}"></option>@endforeach
                    @foreach ($resources as $r)<option value="{{ $r->handle() }}"></option>@endforeach
                </datalist>
            </div>
            <div>
                <label class="label">{{ __('Mode') }}</label>
                <select class="input" x-model="mode"><option value="create">create</option><option value="update">update</option><option value="upsert">upsert</option></select>
            </div>
            <div>
                <label class="label">{{ __('Match on') }}</label>
                <input class="input" x-model="match_on">
            </div>
        </div>
        <div>
            <label class="label">{{ __('CSV file') }}</label>
            <input type="file" accept=".csv,text/csv" class="input" x-ref="csv" @change="preview">
        </div>
        <template x-if="headers.length">
            <div class="space-y-2">
                <p class="text-sm font-medium">{{ __('Column → field mapping') }}</p>
                <template x-for="h in headers" :key="h">
                    <div class="flex items-center gap-2 text-sm">
                        <span class="w-40 truncate" x-text="h"></span>
                        <span>→</span>
                        <input class="input" :value="mapping[h] || h" @input="mapping[h] = $event.target.value" placeholder="field handle">
                    </div>
                </template>
                <div class="overflow-x-auto text-xs">
                    <table class="min-w-full"><thead><tr><template x-for="h in headers" :key="'th'+h"><th class="border px-2 py-1" x-text="h"></th></template></tr></thead>
                    <tbody><template x-for="(row,i) in previewRows" :key="i"><tr><template x-for="h in headers" :key="h+i"><td class="border px-2 py-1" x-text="row[h]"></td></template></tr></template></tbody></table>
                </div>
            </div>
        </template>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="checkbox" x-model="dry_run"> {{ __('Dry run') }}</label>
        <button type="button" class="btn" @click="start" :disabled="!path || busy">{{ __('Start') }}</button>
        <div x-show="job" class="text-sm" x-cloak>
            <div class="h-2 overflow-hidden rounded bg-zinc-200"><div class="h-full bg-zinc-800" :style="'width:'+(job?.percent||0)+'%'"></div></div>
            <p class="mt-1" x-text="(job?.percent||0)+'% — '+(job?.message||job?.status)"></p>
            <template x-if="job?.errors?.length"><ul class="mt-2 list-disc pl-5 text-red-700"><template x-for="e in job.errors.slice(0,30)" :key="e.message+e.row"><li x-text="(e.row?e.row+': ':'')+e.message"></li></template></ul></template>
        </div>
    </div>
    <script>
        function csvWizard() {
            return {
                target: 'collection', handle: 'blog', mode: 'create', match_on: 'slug', dry_run: false,
                path: null, headers: [], previewRows: [], mapping: {}, job: null, busy: false,
                async preview() {
                    const fd = new FormData();
                    fd.append('csv', this.$refs.csv.files[0]);
                    fd.append('target', this.target);
                    fd.append('handle', this.handle);
                    fd.append('_token', @json(csrf_token()));
                    const res = await fetch(@json(route('crom.import.csv.preview')), { method: 'POST', body: fd, headers: { 'Accept': 'application/json' }});
                    const data = await res.json();
                    this.path = data.options?.path || null;
                    // After prepare, summary has headers; job stores path in options
                    this.headers = data.summary?.headers || [];
                    this.previewRows = data.summary?.preview || [];
                    this.path = data.options?.path;
                    this.mapping = Object.fromEntries(this.headers.map(h => [h, h]));
                    // Keep job id unused; restart on start with mapping
                    this._prepared = data;
                },
                async start() {
                    this.busy = true;
                    // Invert mapping UI (column→field) to field→column
                    const fieldMap = {};
                    Object.entries(this.mapping).forEach(([col, field]) => { if (field) fieldMap[field] = col; });
                    const res = await fetch(@json(route('crom.import.csv.start')), {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
                        body: JSON.stringify({
                            path: this.path, target: this.target, handle: this.handle, mode: this.mode,
                            match_on: this.match_on, mapping: fieldMap, dry_run: this.dry_run, delimiter: ',',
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
