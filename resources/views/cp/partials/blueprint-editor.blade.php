@props(['state', 'fieldtypes', 'fieldsets', 'saveUrl', 'tabbed' => true])
<div x-data="cromBlueprintEditor(@js([
        'blueprint' => $state,
        'fieldtypes' => $fieldtypes,
        'fieldsets' => $fieldsets,
        'saveUrl' => $saveUrl,
        'tabbed' => $tabbed,
        'text' => [
            'untitled' => __('Untitled field'),
            'fieldset' => __('Fieldset'),
            'tab' => __('Tab'),
            'confirmTab' => __('Delete this tab and its fields?'),
        ],
    ]))" @keydown.window.prevent.ctrl.s="save()" @keydown.window.prevent.meta.s="save()">

    <div class="sticky top-14 z-10 -mx-4 mb-6 flex flex-wrap items-end gap-4 border-b border-zinc-200 bg-zinc-50/95 px-4 py-3 backdrop-blur sm:-mx-6 sm:px-6">
        <div class="min-w-[16rem] flex-1">
            <label for="bp-title" class="label">{{ __('Title') }}</label>
            <input id="bp-title" type="text" class="input mt-1" :class="error('title') && 'input-error'" x-model="blueprint.title">
            <p class="error mt-1" x-show="error('title')" x-text="error('title')"></p>
        </div>
        <template x-if="blueprint.seo !== null">
            <label class="flex items-center gap-3 pb-2 text-sm">
                <input type="checkbox" class="peer sr-only" x-model="blueprint.seo">
                <span class="toggle"></span>
                <span>{{ __('SEO tab') }}</span>
            </label>
        </template>
        <div class="flex items-center gap-3 pb-0.5">
            <span x-show="dirty" x-cloak class="text-xs text-zinc-500">{{ __('Unsaved changes') }}</span>
            <button type="button" class="btn btn-primary" @click="save()" :disabled="saving">
                <span x-text="saving ? @js(__('Saving…')) : @js(__('Save'))"></span>
            </button>
        </div>
    </div>

    @if ($tabbed)
        <div class="mb-4 flex flex-wrap items-center gap-1 border-b border-zinc-200" role="tablist">
            <template x-for="(t, index) in blueprint.tabs" :key="t._id">
                <button type="button" role="tab" class="tab" :class="index === activeTab && 'tab-active'" :aria-selected="index === activeTab"
                        @click="activeTab = index; editing = null"
                        @dragover.prevent @drop.prevent="dropOnTab(index)">
                    <span x-text="t.title || t.handle"></span>
                    <span class="rounded-full bg-zinc-100 px-1.5 text-[10px] text-zinc-500" x-text="t.items.length"></span>
                    <span x-show="tabHasError(index)" class="h-1.5 w-1.5 rounded-full bg-red-500"></span>
                </button>
            </template>
            <button type="button" class="btn btn-ghost btn-sm ml-1" @click="addTab()">
                <x-crom::icon name="plus" class="h-4 w-4" /> {{ __('Add tab') }}
            </button>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <section class="card p-4 sm:p-5" x-show="tab">
            @if ($tabbed)
                <template x-if="tab">
                    <div class="mb-4 flex flex-wrap items-end gap-3 border-b border-zinc-100 pb-4">
                        <div class="min-w-[10rem] flex-1">
                            <label class="label" :for="'tab-title-' + tab._id">{{ __('Tab title') }}</label>
                            <input type="text" class="input mt-1" :id="'tab-title-' + tab._id" :value="tab.title" @input="renameTab(tab, $event.target.value)">
                        </div>
                        <div class="w-40">
                            <label class="label" :for="'tab-handle-' + tab._id">{{ __('Handle') }}</label>
                            <input type="text" class="input mt-1 font-mono" :id="'tab-handle-' + tab._id" x-model="tab.handle" @input="tab._autoHandle = false"
                                   :class="error('tabs.' + activeTab + '.handle') && 'input-error'">
                        </div>
                        <div class="flex items-center gap-1 pb-1">
                            <button type="button" class="icon-btn" @click="moveTab(activeTab, -1)" aria-label="{{ __('Move tab left') }}"><x-crom::icon name="chevron-left" class="h-4 w-4" /></button>
                            <button type="button" class="icon-btn" @click="moveTab(activeTab, 1)" aria-label="{{ __('Move tab right') }}"><x-crom::icon name="chevron-right" class="h-4 w-4" /></button>
                            <button type="button" class="icon-btn hover:text-red-600" @click="removeTab(activeTab)" aria-label="{{ __('Delete tab') }}"><x-crom::icon name="trash" class="h-4 w-4" /></button>
                        </div>
                        <p class="error w-full" x-show="error('tabs.' + activeTab + '.handle')" x-text="error('tabs.' + activeTab + '.handle')"></p>
                        <p class="help w-full" x-show="tab.handle === 'sidebar'">{{ __('Fields in the "sidebar" tab appear beside the other tabs in the entry editor.') }}</p>
                    </div>
                </template>
            @endif

            <ul class="space-y-2" @dragover.prevent @drop.prevent="drop()">
                <template x-for="(item, index) in (tab ? tab.items : [])" :key="item._id">
                    <li draggable="true" @dragstart="dragStart($event, index)" @dragend="dragEnd()" @dragover.prevent="dragOver($event, index)"
                        class="group relative flex items-center gap-3 rounded-lg bg-white px-3 py-2.5 ring-1 transition"
                        :class="{
                            'ring-accent-500 ring-2': editing === item,
                            'ring-red-300 bg-red-50/40': itemHasError(activeTab, index) && editing !== item,
                            'ring-zinc-200 hover:ring-zinc-300': editing !== item && !itemHasError(activeTab, index),
                            'opacity-40': dragging && dragging.tab === activeTab && dragging.index === index,
                        }">
                        <span x-show="dropAt && dropAt.tab === activeTab && dropAt.index === index" class="absolute -top-1.5 left-2 right-2 h-0.5 rounded bg-accent-500"></span>
                        <span x-show="dropAt && dropAt.tab === activeTab && dropAt.index === index + 1 && index === tab.items.length - 1" class="absolute -bottom-1.5 left-2 right-2 h-0.5 rounded bg-accent-500"></span>
                        <span class="cursor-grab text-zinc-300 group-hover:text-zinc-500" aria-hidden="true"><x-crom::icon name="grip" class="h-4 w-4" /></span>

                        <template x-if="item.kind === 'field'">
                            <button type="button" class="flex min-w-0 flex-1 items-center gap-3 text-left" @click="edit(item)">
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-medium text-zinc-900">
                                        <span x-text="label(item)"></span><span x-show="item.config.required" class="text-red-500"> *</span>
                                    </span>
                                    <span class="block truncate font-mono text-xs text-zinc-400" x-text="item.handle || '—'"></span>
                                </span>
                                <span x-show="item.config.width && item.config.width != 100" class="hidden text-xs text-zinc-400 sm:inline" x-text="item.config.width + '%'"></span>
                                <span class="badge bg-zinc-100 text-zinc-600" x-text="fieldtype(item.type).title"></span>
                            </button>
                        </template>
                        <template x-if="item.kind === 'import'">
                            <div class="flex min-w-0 flex-1 flex-wrap items-center gap-3">
                                <span class="badge bg-accent-50 text-accent-700"><x-crom::icon name="stack" class="h-3.5 w-3.5" /> {{ __('Fieldset') }}</span>
                                <select class="input w-auto py-1" x-model="item.fieldset" :aria-label="@js(__('Fieldset'))">
                                    <template x-for="handle in fieldsets" :key="handle"><option :value="handle" x-text="handle" :selected="handle === item.fieldset"></option></template>
                                </select>
                                <label class="flex items-center gap-2 text-xs text-zinc-500">
                                    {{ __('Prefix') }}
                                    <input type="text" class="input w-28 py-1 font-mono" x-model="item.prefix" placeholder="—">
                                </label>
                                <span class="error w-full" x-show="error('tabs.' + activeTab + '.items.' + index + '.fieldset') || error('tabs.' + activeTab + '.items.' + index + '.prefix')"
                                      x-text="error('tabs.' + activeTab + '.items.' + index + '.fieldset') || error('tabs.' + activeTab + '.items.' + index + '.prefix')"></span>
                            </div>
                        </template>

                        <div class="flex items-center opacity-60 group-hover:opacity-100">
                            <button type="button" class="icon-btn" @click="moveItem(index, -1)" aria-label="{{ __('Move up') }}"><x-crom::icon name="chevron-up" class="h-4 w-4" /></button>
                            <button type="button" class="icon-btn" @click="moveItem(index, 1)" aria-label="{{ __('Move down') }}"><x-crom::icon name="chevron-down" class="h-4 w-4" /></button>
                            <button type="button" class="icon-btn" @click="duplicate(activeTab, index)" aria-label="{{ __('Duplicate') }}"><x-crom::icon name="copy" class="h-4 w-4" /></button>
                            <button type="button" class="icon-btn hover:text-red-600" @click="remove(activeTab, index)" aria-label="{{ __('Remove') }}"><x-crom::icon name="trash" class="h-4 w-4" /></button>
                        </div>
                    </li>
                </template>
            </ul>

            <p x-show="tab && !tab.items.length" class="rounded-lg border-2 border-dashed border-zinc-200 px-4 py-8 text-center text-sm text-zinc-500">
                {{ __('No fields yet.') }}
            </p>

            <button type="button" class="btn btn-secondary mt-4 w-full" @click="openPicker()">
                <x-crom::icon name="plus" class="h-4 w-4" /> {{ __('Add field') }}
            </button>
        </section>

        <aside class="lg:sticky lg:top-36 lg:self-start">
            <div class="card p-5 text-sm text-zinc-500" x-show="!editing">
                <p>{{ __('Select a field to edit its settings. Drag fields to reorder them, or drop them on a tab to move them there.') }}</p>
                @if ($note ?? null)
                    <p class="mt-3">{{ $note }}</p>
                @endif
            </div>

            <template x-if="editing">
                <div class="card divide-y divide-zinc-100" x-ref="settings">
                    <div class="flex items-center justify-between px-5 py-3">
                        <h2 class="text-sm font-semibold">{{ __('Field settings') }}</h2>
                        <button type="button" class="icon-btn" @click="closeEditor()" aria-label="{{ __('Close') }}"><x-crom::icon name="x" class="h-4 w-4" /></button>
                    </div>
                    <div class="space-y-4 px-5 py-4">
                        <div>
                            <label class="label" for="field-display">{{ __('Display name') }}</label>
                            <input id="field-display" type="text" class="input mt-1" :value="editing.config.display" @input="setDisplay($event.target.value)">
                        </div>
                        <div>
                            <label class="label" for="field-handle">{{ __('Handle') }}</label>
                            <input id="field-handle" type="text" class="input mt-1 font-mono" :value="editing.handle" @input="setHandle($event.target.value)"
                                   :class="error('tabs.' + activeTab + '.items.' + tab.items.indexOf(editing) + '.handle') && 'input-error'">
                            <p class="error mt-1" x-text="error('tabs.' + activeTab + '.items.' + tab.items.indexOf(editing) + '.handle')"></p>
                            <p class="help mt-1">{{ __('The variable name used in templates. Dots store nested values (seo.title).') }}</p>
                        </div>
                        <div>
                            <label class="label" for="field-type">{{ __('Fieldtype') }}</label>
                            <select id="field-type" class="input mt-1" :value="editing.type" @change="changeType($event.target.value)">
                                <template x-for="type in fieldtypes" :key="type.handle"><option :value="type.handle" x-text="type.title" :selected="type.handle === editing.type"></option></template>
                            </select>
                        </div>
                        <div>
                            <label class="label" for="field-instructions">{{ __('Instructions') }}</label>
                            <textarea id="field-instructions" rows="2" class="input mt-1" x-model="editing.config.instructions"></textarea>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="label" for="field-width">{{ __('Width') }}</label>
                                <select id="field-width" class="input mt-1" x-model.number="editing.config.width">
                                    @foreach (\Crom\Blueprints\Field::WIDTHS as $width)
                                        <option value="{{ $width }}">{{ $width }}%</option>
                                    @endforeach
                                </select>
                            </div>
                            <label class="flex items-center gap-3 self-end pb-2 text-sm">
                                <input type="checkbox" class="peer sr-only" x-model="editing.config.required">
                                <span class="toggle"></span> {{ __('Required') }}
                            </label>
                        </div>
                        <div>
                            <label class="label" for="field-rules">{{ __('Validation rules') }}</label>
                            <input id="field-rules" type="text" class="input mt-1 font-mono" x-model="editing.config.rules" placeholder="max:120|email">
                            <p class="help mt-1">{{ __('Laravel validation rules, separated by |.') }}</p>
                        </div>
                    </div>

                    <div class="space-y-4 px-5 py-4" x-show="editingType && editingType.options.length">
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-zinc-500" x-text="editingType.title + ' ' + @js(__('options'))"></h3>
                        <template x-for="option in editingType.options" :key="option.key">
                            <div>
                                <template x-if="option.type === 'toggle'">
                                    <label class="flex items-center gap-3 text-sm">
                                        <input type="checkbox" class="peer sr-only" x-model="editing.config[option.key]">
                                        <span class="toggle"></span> <span x-text="option.display"></span>
                                    </label>
                                </template>
                                <template x-if="option.type !== 'toggle'">
                                    <label class="label" :for="'opt-' + option.key" x-text="option.display"></label>
                                </template>
                                <template x-if="option.type === 'text'">
                                    <input type="text" class="input mt-1" :id="'opt-' + option.key" x-model="editing.config[option.key]">
                                </template>
                                <template x-if="option.type === 'textarea'">
                                    <textarea rows="3" class="input mt-1" :id="'opt-' + option.key" x-model="editing.config[option.key]"></textarea>
                                </template>
                                <template x-if="option.type === 'integer'">
                                    <input type="number" class="input mt-1" :id="'opt-' + option.key" x-model.number="editing.config[option.key]">
                                </template>
                                <template x-if="option.type === 'select'">
                                    <select class="input mt-1" :id="'opt-' + option.key" x-model="editing.config[option.key]">
                                        <option value="">{{ __('Default') }}</option>
                                        <template x-for="choice in option.choices" :key="choice.value"><option :value="choice.value" x-text="choice.label" :selected="choice.value === editing.config[option.key]"></option></template>
                                    </select>
                                </template>
                                <template x-if="option.type === 'list'">
                                    <div class="mt-1">
                                        <template x-if="option.choices.length">
                                            <div class="flex flex-wrap gap-2">
                                                <template x-for="choice in option.choices" :key="choice.value">
                                                    <label class="flex items-center gap-1.5 rounded-md px-2 py-1 text-sm ring-1 ring-zinc-200">
                                                        <input type="checkbox" class="checkbox" :checked="editing.config[option.key].includes(choice.value)" @change="toggleListValue(option.key, choice.value)">
                                                        <span x-text="choice.label"></span>
                                                    </label>
                                                </template>
                                            </div>
                                        </template>
                                        <template x-if="!option.choices.length">
                                            <input type="text" class="input" :id="'opt-' + option.key" :value="editing.config[option.key].join(', ')"
                                                   @change="editing.config[option.key] = $event.target.value.split(',').map(v => v.trim()).filter(Boolean)">
                                        </template>
                                    </div>
                                </template>
                                <template x-if="option.type === 'options'">
                                    <div class="mt-1 space-y-2">
                                        <template x-for="(row, rowIndex) in editing.config[option.key]" :key="rowIndex">
                                            <div class="flex items-center gap-2">
                                                <input type="text" class="input font-mono" x-model="row.value" placeholder="{{ __('value') }}" :aria-label="@js(__('Value'))">
                                                <input type="text" class="input" x-model="row.label" placeholder="{{ __('Label') }}" :aria-label="@js(__('Label'))">
                                                <button type="button" class="icon-btn shrink-0 hover:text-red-600" @click="editing.config[option.key].splice(rowIndex, 1)" aria-label="{{ __('Remove') }}"><x-crom::icon name="x" class="h-4 w-4" /></button>
                                            </div>
                                        </template>
                                        <button type="button" class="btn btn-ghost btn-sm" @click="addOption(option.key)"><x-crom::icon name="plus" class="h-4 w-4" /> {{ __('Add option') }}</button>
                                    </div>
                                </template>
                                <p class="help mt-1" x-show="option.instructions" x-text="option.instructions"></p>
                            </div>
                        </template>
                    </div>

                    <div class="space-y-2 px-5 py-4">
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-zinc-500">{{ __('Show when') }}</h3>
                        <p class="help">{{ __('Only show this field when other fields have these values (all must match). Separate several values with commas.') }}</p>
                        <template x-for="(condition, conditionIndex) in editing.config.conditions" :key="conditionIndex">
                            <div class="flex items-center gap-2">
                                <input type="text" class="input font-mono" x-model="condition.field" placeholder="{{ __('field') }}" :aria-label="@js(__('Field handle'))">
                                <span class="text-zinc-400">=</span>
                                <input type="text" class="input" x-model="condition.value" placeholder="true" :aria-label="@js(__('Value'))">
                                <button type="button" class="icon-btn shrink-0 hover:text-red-600" @click="editing.config.conditions.splice(conditionIndex, 1)" aria-label="{{ __('Remove') }}"><x-crom::icon name="x" class="h-4 w-4" /></button>
                            </div>
                        </template>
                        <button type="button" class="btn btn-ghost btn-sm" @click="addCondition()"><x-crom::icon name="plus" class="h-4 w-4" /> {{ __('Add condition') }}</button>
                    </div>
                </div>
            </template>
        </aside>
    </div>

    <div x-cloak x-show="picker" x-transition.opacity class="fixed inset-0 z-40 grid place-items-center bg-zinc-900/40 p-4" @keydown.escape.window="picker = false">
        <div class="card flex max-h-[85vh] w-full max-w-2xl flex-col" @click.outside="picker = false" role="dialog" aria-modal="true" aria-labelledby="picker-title">
            <div class="flex items-center gap-3 border-b border-zinc-100 px-5 py-3">
                <h2 id="picker-title" class="flex-1 text-sm font-semibold">{{ __('Add a field') }}</h2>
                <button type="button" class="icon-btn" @click="picker = false" aria-label="{{ __('Close') }}"><x-crom::icon name="x" class="h-4 w-4" /></button>
            </div>
            <div class="px-5 pt-4">
                <input type="search" x-ref="pickerSearch" class="input" x-model="pickerSearch" placeholder="{{ __('Search fieldtypes…') }}" aria-label="{{ __('Search fieldtypes') }}">
            </div>
            <div class="overflow-y-auto p-5">
                <div class="grid gap-2 sm:grid-cols-2">
                    <template x-for="type in filteredTypes" :key="type.handle">
                        <button type="button" class="rounded-lg p-3 text-left ring-1 ring-zinc-200 transition hover:bg-accent-50 hover:ring-accent-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent-500" @click="addField(type.handle)">
                            <span class="block text-sm font-medium" x-text="type.title"></span>
                            <span class="block text-xs text-zinc-500" x-text="type.description"></span>
                        </button>
                    </template>
                </div>
                <template x-if="fieldsets.length">
                    <div class="mt-6">
                        <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-zinc-500">{{ __('Link a fieldset') }}</h3>
                        <div class="flex flex-wrap gap-2">
                            <template x-for="handle in fieldsets" :key="handle">
                                <button type="button" class="btn btn-secondary btn-sm" @click="addImport(handle)"><x-crom::icon name="stack" class="h-4 w-4" /> <span x-text="handle"></span></button>
                            </template>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>
</div>
