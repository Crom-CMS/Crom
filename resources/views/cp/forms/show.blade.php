@php
    $open = str_repeat('{', 2);
    $close = str_repeat('}', 2);
@endphp
<x-crom::layout :title="$form->title()">
    <div x-data="{ settings: {{ $errors->any() ? 'true' : 'false' }} }">
        <x-crom::page-header :title="$form->title()" :back="['url' => route('crom.forms.index'), 'label' => __('Forms')]"
                             :subtitle="$form->storesSubmissions() ? trans_choice(':count submission|:count submissions', $submissions->total(), ['count' => $submissions->total()]) : __('Submissions are not stored; they are only emailed.')">
            <x-slot:actions>
                <button type="button" class="btn btn-ghost" @click="settings = !settings"><x-crom::icon name="wrench" class="h-4 w-4" /> {{ __('Settings') }}</button>
                <a href="{{ route('crom.blueprints.edit', ['forms', $form->handle(), $form->handle()]) }}" class="btn btn-ghost"><x-crom::icon name="blueprint" class="h-4 w-4" /> {{ __('Fields') }}</a>
                @if ($submissions->total() > 0)
                    <a href="{{ route('crom.forms.export', $form->handle()) }}" class="btn btn-primary"><x-crom::icon name="upload" class="h-4 w-4 rotate-180" /> {{ __('Export CSV') }}</a>
                @endif
            </x-slot:actions>
        </x-crom::page-header>

        <div x-cloak x-show="settings" class="card mb-6 p-5">
            <form method="POST" action="{{ route('crom.forms.update', $form->handle()) }}" class="grid gap-4 sm:grid-cols-2"
                  x-data="{ emails: @js(array_values($notifications)) }">
                @csrf @method('PUT')
                <div>
                    <label for="fm-title" class="label">{{ __('Title') }}</label>
                    <input id="fm-title" name="title" type="text" class="input mt-1" value="{{ old('title', $form->title()) }}" required maxlength="100">
                    @error('title') <p class="error mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="fm-submit" class="label">{{ __('Button label') }}</label>
                    <input id="fm-submit" name="submit_label" type="text" class="input mt-1" value="{{ old('submit_label', $form->get('submit_label')) }}" placeholder="{{ __('Send') }}" maxlength="60">
                    @error('submit_label') <p class="error mt-1">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="fm-success" class="label">{{ __('Success message') }}</label>
                    <input id="fm-success" name="success_message" type="text" class="input mt-1" value="{{ old('success_message', $form->get('success_message')) }}" placeholder="{{ __('Thank you! Your message has been sent.') }}" maxlength="500">
                    @error('success_message') <p class="error mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="fm-redirect" class="label">{{ __('Redirect after sending') }} <span class="font-normal text-zinc-400">({{ __('optional') }})</span></label>
                    <input id="fm-redirect" name="redirect" type="text" class="input mt-1 font-mono" value="{{ old('redirect', $form->get('redirect')) }}" placeholder="/thank-you">
                    <p class="help mt-1">{{ __('Leave empty to come back to the form and show the success message.') }}</p>
                    @error('redirect') <p class="error mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="fm-honeypot" class="label">{{ __('Honeypot field') }}</label>
                    <input id="fm-honeypot" name="honeypot" type="text" class="input mt-1 font-mono" value="{{ old('honeypot', $form->get('honeypot')) }}" placeholder="{{ \Crom\Forms\Form::DEFAULT_HONEYPOT }}" maxlength="40">
                    <p class="help mt-1">{{ __('A hidden field only bots fill in. Submissions that fill it are silently dropped.') }}</p>
                    @error('honeypot') <p class="error mt-1">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2">
                    <input type="hidden" name="store" value="0">
                    <label class="inline-flex items-center gap-2 text-sm">
                        <input type="checkbox" name="store" value="1" class="checkbox" @checked(old('store', $form->storesSubmissions()))>
                        {{ __('Store submissions') }}
                    </label>
                </div>

                <fieldset class="sm:col-span-2">
                    <legend class="label">{{ __('Email notifications') }}</legend>
                    <p class="help mt-1">{{ __('Sent right away with the site\'s mail settings. Separate several recipients with commas.') }}</p>
                    <div class="mt-3 space-y-3">
                        <template x-for="(email, i) in emails" :key="i">
                            <div class="grid gap-3 rounded-md border border-zinc-200 p-3 sm:grid-cols-[1fr_1fr_12rem_auto] sm:items-end">
                                <div>
                                    <label class="label" :for="'fm-email-to-' + i">{{ __('To') }}</label>
                                    <input type="text" class="input mt-1" :id="'fm-email-to-' + i" :name="'email[' + i + '][to]'" x-model="email.to" placeholder="you@example.com" required>
                                </div>
                                <div>
                                    <label class="label" :for="'fm-email-subject-' + i">{{ __('Subject') }}</label>
                                    <input type="text" class="input mt-1" :id="'fm-email-subject-' + i" :name="'email[' + i + '][subject]'" x-model="email.subject" placeholder="{{ __('New submission: :form', ['form' => $form->title()]) }}">
                                </div>
                                <div>
                                    <label class="label" :for="'fm-email-reply-' + i">{{ __('Reply to') }}</label>
                                    <select class="input mt-1" :id="'fm-email-reply-' + i" :name="'email[' + i + '][reply_to]'" x-model="email.reply_to">
                                        <option value="">{{ __('Nobody') }}</option>
                                        @foreach ($fieldChoices as $handle => $label)
                                            <option value="{{ $handle }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <button type="button" class="btn btn-ghost btn-sm text-red-600 hover:bg-red-50" @click="emails.splice(i, 1)" :aria-label="@js(__('Remove notification'))">
                                    <x-crom::icon name="trash" class="h-4 w-4" />
                                </button>
                            </div>
                        </template>
                    </div>
                    @if ($errors->has('email.*'))
                        <p class="error mt-2">{{ collect($errors->get('email.*'))->flatten()->first() }}</p>
                    @endif
                    <button type="button" class="btn btn-ghost btn-sm mt-3" @click="emails.push({ to: '', subject: '', reply_to: '' })">
                        <x-crom::icon name="plus" class="h-4 w-4" /> {{ __('Add notification') }}
                    </button>
                </fieldset>

                <div class="sm:col-span-2">
                    <button type="submit" class="btn btn-primary">{{ __('Save settings') }}</button>
                </div>
            </form>

            <div class="mt-4 border-t border-zinc-100 pt-4">
                <p class="label">{{ __('Use it in a template') }}</p>
                <pre class="mt-1 overflow-x-auto rounded-md bg-zinc-50 p-3 font-mono text-xs text-zinc-700">{{ $open }} form:{{ $form->handle() }} {{ $close }}

&lt;x-crom::form handle="{{ $form->handle() }}" /&gt;</pre>
            </div>

            <form method="POST" action="{{ route('crom.forms.destroy', $form->handle()) }}" class="mt-4 border-t border-zinc-100 pt-4"
                  x-data @submit="if (! confirm(@js(__('Delete this form and all its submissions?')))) $event.preventDefault()">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-ghost btn-sm text-red-600 hover:bg-red-50"><x-crom::icon name="trash" class="h-4 w-4" /> {{ __('Delete form') }}</button>
            </form>
        </div>

        <div class="card overflow-hidden" x-data="{ selected: [] }">
            @if ($submissions->isEmpty())
                <p class="px-5 py-10 text-center text-sm text-zinc-500">{{ __('No submissions yet.') }}</p>
            @else
                <form method="POST" action="{{ route('crom.forms.submissions.bulk-destroy', $form->handle()) }}"
                      @submit="if (! selected.length || ! confirm(@js(__('Delete the selected submissions? This cannot be undone.')))) $event.preventDefault()">
                    @csrf @method('DELETE')
                    <template x-for="id in selected" :key="id">
                        <input type="hidden" name="ids[]" :value="id">
                    </template>
                    <div x-show="selected.length" x-cloak class="flex flex-wrap items-center gap-2 border-b border-zinc-200 bg-accent-50 px-4 py-2 text-sm dark:border-zinc-800 dark:bg-accent-950/40">
                        <span class="font-medium" x-text="selected.length + ' {{ __('selected') }}'"></span>
                        <button type="submit" class="btn btn-danger btn-sm">{{ __('Delete') }}</button>
                        <button type="button" class="btn btn-ghost btn-sm" @click="selected = []">{{ __('Clear') }}</button>
                    </div>
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead>
                            <tr>
                                <th scope="col" class="w-10">
                                    <input type="checkbox" class="checkbox" aria-label="{{ __('Select all on this page') }}"
                                           @change="selected = $event.target.checked ? @js($submissions->getCollection()->map->id()->values()) : []">
                                </th>
                                <th scope="col">{{ __('Date') }}</th>
                                @foreach ($columns as $field)
                                    <th scope="col">{{ $field->display() }}</th>
                                @endforeach
                                <th scope="col"><span class="sr-only">{{ __('Actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($submissions as $submission)
                                <tr>
                                    <td>
                                        <input type="checkbox" class="checkbox" value="{{ $submission->id() }}"
                                               :checked="selected.includes(@js($submission->id()))"
                                               @change="selected = $event.target.checked ? [...selected, @js($submission->id())] : selected.filter((id) => id !== @js($submission->id()))"
                                               aria-label="{{ __('Select submission') }}">
                                    </td>
                                    <td class="whitespace-nowrap">
                                        <a href="{{ route('crom.forms.submissions.show', [$form->handle(), $submission->id()]) }}" class="font-medium hover:text-accent-700">{{ $submission->date()->format('Y-m-d H:i') }}</a>
                                    </td>
                                    @foreach ($columns as $field)
                                        <td class="max-w-xs truncate text-zinc-600">{{ \Illuminate\Support\Str::limit($submission->text($field->handle()), 80) }}</td>
                                    @endforeach
                                    <td class="text-right">
                                        <a href="{{ route('crom.forms.submissions.show', [$form->handle(), $submission->id()]) }}" class="btn btn-ghost btn-sm"><x-crom::icon name="eye" class="h-4 w-4" /> <span class="sr-only">{{ __('View') }}</span></a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                </form>
                @if ($submissions->hasPages())
                    <nav class="flex items-center justify-between border-t border-zinc-100 px-5 py-3 text-sm" aria-label="{{ __('Pagination') }}">
                        <span class="text-zinc-500">{{ __('Page :page of :last', ['page' => $submissions->currentPage(), 'last' => $submissions->lastPage()]) }}</span>
                        <div class="flex gap-2">
                            @if ($submissions->previousPageUrl())
                                <a href="{{ $submissions->previousPageUrl() }}" class="btn btn-ghost btn-sm"><x-crom::icon name="chevron-left" class="h-4 w-4" /> {{ __('Newer') }}</a>
                            @endif
                            @if ($submissions->nextPageUrl())
                                <a href="{{ $submissions->nextPageUrl() }}" class="btn btn-ghost btn-sm">{{ __('Older') }} <x-crom::icon name="chevron-right" class="h-4 w-4" /></a>
                            @endif
                        </div>
                    </nav>
                @endif
            @endif
        </div>
    </div>
</x-crom::layout>
