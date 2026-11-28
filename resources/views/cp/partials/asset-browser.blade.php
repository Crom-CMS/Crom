@php
    $mode ??= 'manage';
    $folder ??= '';
    $max ??= null;
@endphp
<div x-data="cromAssetBrowser({
        mode: @js($mode),
        folder: @js($folder),
        max: @js($max),
        urls: {
            browse: @js(route('crom.assets.browse')),
            upload: @js(route('crom.assets.upload')),
            meta: @js(route('crom.assets.meta')),
            destroy: @js(route('crom.assets.destroy')),
            folders: @js(route('crom.assets.folders.store')),
            deleteFolder: @js(route('crom.assets.folders.destroy')),
        },
        text: {
            confirmDelete: @js(__('Delete this file? Pages using it will show nothing in its place.')),
            folderName: @js(__('Folder name')),
            confirmFolder: @js(__('Delete this empty folder?')),
            saved: @js(__('File details saved.')),
        },
     })"
     @dragover.prevent="dropping = true" @dragleave.self="dropping = false" @drop.prevent="dropping = false; upload($event.dataTransfer.files)"
     class="relative space-y-4">

    <div class="flex flex-wrap items-center gap-2">
        <nav aria-label="{{ __('Folder') }}" class="flex min-w-0 flex-1 flex-wrap items-center gap-1 text-sm">
            <button type="button" class="rounded px-1.5 py-0.5 font-medium hover:bg-zinc-100" @click="open('')">{{ __('Assets') }}</button>
            <template x-for="crumb in breadcrumbs" :key="crumb.path">
                <span class="flex items-center gap-1">
                    <x-crom::icon name="chevron-right" class="h-3.5 w-3.5 text-zinc-400" />
                    <button type="button" class="rounded px-1.5 py-0.5 hover:bg-zinc-100" @click="open(crumb.path)" x-text="crumb.name"></button>
                </span>
            </template>
        </nav>
        <div class="inline-flex rounded-md shadow-sm" role="group" aria-label="{{ __('Layout') }}">
            <button type="button" class="btn btn-sm rounded-r-none" :class="layout === 'grid' ? 'btn-primary' : 'btn-secondary'" @click="layout = 'grid'" :aria-pressed="layout === 'grid'">{{ __('Grid') }}</button>
            <button type="button" class="btn btn-sm -ml-px rounded-l-none" :class="layout === 'list' ? 'btn-primary' : 'btn-secondary'" @click="layout = 'list'" :aria-pressed="layout === 'list'">{{ __('List') }}</button>
        </div>
        <button type="button" class="btn btn-secondary btn-sm" @click="createFolder()"><x-crom::icon name="folder" class="h-4 w-4" /> {{ __('New folder') }}</button>
        <label class="btn btn-primary btn-sm cursor-pointer focus-within:ring-2 focus-within:ring-accent-500">
            <x-crom::icon name="upload" class="h-4 w-4" /> {{ __('Upload') }}
            <input type="file" multiple class="sr-only" @change="upload($event.target.files); $event.target.value = ''">
        </label>
    </div>

    <div x-show="dropping" x-cloak class="pointer-events-none absolute inset-0 z-10 grid place-items-center rounded-lg border-2 border-dashed border-accent-500 bg-accent-50/80 text-sm font-medium text-accent-800">
        {{ __('Drop files to upload') }}
    </div>

    <p x-show="error" x-cloak x-text="error" class="rounded-md bg-red-50 p-3 text-sm text-red-700 ring-1 ring-red-200" role="alert"></p>
    <p x-show="uploading" x-cloak class="text-sm text-zinc-500" role="status">{{ __('Uploading…') }}</p>
    <p x-show="loading" class="text-sm text-zinc-500" role="status">{{ __('Loading…') }}</p>

    <div x-show="!loading" class="grid gap-4" :class="details ? 'lg:grid-cols-[minmax(0,1fr)_18rem]' : ''">
        <div class="min-w-0 space-y-3">
            <ul x-show="folders.length" class="flex flex-wrap gap-2">
                <template x-for="item in folders" :key="item.path">
                    <li class="group flex items-center rounded-md bg-white ring-1 ring-zinc-200">
                        <button type="button" class="flex items-center gap-2 px-3 py-2 text-sm hover:text-accent-700" @click="open(item.path)">
                            <x-crom::icon name="folder" class="h-4 w-4 text-zinc-400" /> <span x-text="item.name"></span>
                        </button>
                        <button type="button" x-show="mode === 'manage'" class="icon-btn mr-1 opacity-0 group-hover:opacity-100 focus:opacity-100" @click="deleteFolder(item.path)" :aria-label="@js(__('Delete folder')) + ' ' + item.name">
                            <x-crom::icon name="trash" class="h-3.5 w-3.5" />
                        </button>
                    </li>
                </template>
            </ul>

            <div x-show="!assets.length && !folders.length" class="rounded-lg border-2 border-dashed border-zinc-200 px-6 py-12 text-center text-sm text-zinc-500">
                {{ __('This folder is empty. Drag files here or use Upload.') }}
            </div>

            <ul x-show="layout === 'grid' && assets.length" class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-5">
                <template x-for="asset in assets" :key="asset.path">
                    <li>
                        <button type="button" @click="select(asset)"
                                class="group block w-full overflow-hidden rounded-md bg-white text-left ring-1 transition focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500"
                                :class="isSelected(asset) ? 'ring-2 ring-accent-600' : 'ring-zinc-200 hover:ring-zinc-300'"
                                :aria-pressed="isSelected(asset)">
                            <template x-if="asset.is_image"><img :src="asset.url" :alt="asset.alt || ''" loading="lazy" class="aspect-square w-full bg-zinc-100 object-cover"></template>
                            <template x-if="!asset.is_image">
                                <div class="grid aspect-square place-items-center bg-zinc-100 text-xs font-semibold uppercase text-zinc-500" x-text="asset.extension"></div>
                            </template>
                            <span class="block truncate px-2 py-1.5 text-xs" x-text="asset.filename"></span>
                        </button>
                    </li>
                </template>
            </ul>

            <table x-show="layout === 'list' && assets.length" class="table card">
                <thead><tr><th scope="col">{{ __('File') }}</th><th scope="col">{{ __('Size') }}</th><th scope="col" class="hidden sm:table-cell">{{ __('Dimensions') }}</th></tr></thead>
                <tbody>
                    <template x-for="asset in assets" :key="asset.path">
                        <tr @click="select(asset)" class="cursor-pointer" :class="isSelected(asset) ? 'bg-accent-50' : 'hover:bg-zinc-50'">
                            <td><button type="button" class="text-left font-medium" x-text="asset.filename" :aria-pressed="isSelected(asset)"></button></td>
                            <td class="text-zinc-500" x-text="formatSize(asset.size)"></td>
                            <td class="hidden text-zinc-500 sm:table-cell" x-text="asset.width ? asset.width + '×' + asset.height : '—'"></td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <aside x-show="details && mode === 'manage'" x-cloak class="card h-fit space-y-4 p-4" aria-label="{{ __('File details') }}">
            <template x-if="details">
                <div class="space-y-4">
                    <template x-if="details.is_image">
                        <div class="relative cursor-crosshair overflow-hidden rounded-md bg-zinc-100" @click="setFocus($event)" title="{{ __('Click to set the focal point') }}">
                            <img :src="details.url" alt="" class="w-full object-contain">
                            <span class="pointer-events-none absolute h-3 w-3 -translate-x-1/2 -translate-y-1/2 rounded-full bg-accent-500 ring-2 ring-white"
                                  :style="`left:${details.focus_x ?? 50}%;top:${details.focus_y ?? 50}%`"></span>
                        </div>
                    </template>
                    <div class="text-sm">
                        <p class="break-all font-medium" x-text="details.filename"></p>
                        <p class="text-zinc-500" x-text="[formatSize(details.size), details.width ? details.width + '×' + details.height : null].filter(Boolean).join(' · ')"></p>
                        <p class="text-xs text-zinc-400" x-show="details.is_image">{{ __('Click the image to set the focal point for crops.') }}</p>
                    </div>
                    <div class="space-y-1.5">
                        <label for="asset-alt" class="label">{{ __('Alt text') }}</label>
                        <textarea id="asset-alt" rows="2" class="input" x-model="details.alt"></textarea>
                        <p class="help">{{ __('Describe the image for people who cannot see it.') }}</p>
                    </div>
                    <div class="space-y-1.5">
                        <label for="asset-title" class="label">{{ __('Title') }}</label>
                        <input id="asset-title" type="text" class="input" x-model="details.title">
                    </div>
                    <div class="space-y-1.5">
                        <label for="asset-url" class="label">{{ __('URL') }}</label>
                        <input id="asset-url" type="text" readonly class="input font-mono text-xs" :value="details.url" @focus="$event.target.select()">
                    </div>
                    <div class="flex gap-2">
                        <button type="button" class="btn btn-primary btn-sm flex-1" @click="saveMeta()">{{ __('Save') }}</button>
                        <button type="button" class="btn btn-ghost btn-sm text-red-600 hover:bg-red-50" @click="destroy(details)"><x-crom::icon name="trash" class="h-4 w-4" /> {{ __('Delete') }}</button>
                    </div>
                </div>
            </template>
        </aside>
    </div>

    <div x-show="mode === 'pick'" class="sticky bottom-0 flex items-center justify-end gap-3 border-t border-zinc-200 bg-white pt-4">
        <span class="text-sm text-zinc-500" x-text="selected.length + ' ' + @js(__('selected'))"></span>
        <button type="button" class="btn btn-primary" :disabled="!selected.length" @click="$dispatch('crom-assets-picked', { assets: selected })">{{ __('Use selected') }}</button>
    </div>
</div>
