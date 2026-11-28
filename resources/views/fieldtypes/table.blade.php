@php
    $table = is_array($meta) && isset($meta['headers']) ? $meta : $fieldtype->preProcess(data_get($this->values ?? [], preg_replace('/^values\./', '', $model)));
@endphp
<div wire:ignore
     x-data="cromTableField({ model: @js($model), initial: @js($table), maxRows: @js($fieldtype->config('max_rows')), maxCols: @js($fieldtype->config('max_columns')) })"
     class="overflow-x-auto">
    <table class="w-full min-w-[20rem] border-collapse text-sm">
        <thead>
            <tr>
                <template x-for="(header, col) in headers" :key="'h'+col">
                    <th class="border border-zinc-200 p-1">
                        <input type="text" class="input input-sm w-full font-semibold" x-model="headers[col]" @change="sync()" :aria-label="@js(__('Header')) + ' ' + (col + 1)">
                    </th>
                </template>
                <th class="w-8 border border-zinc-200 p-1">
                    <button type="button" class="icon-btn" x-show="canAddCol" @click="addCol()" :aria-label="@js(__('Add column'))"><x-crom::icon name="plus" class="h-4 w-4" /></button>
                </th>
            </tr>
        </thead>
        <tbody>
            <template x-for="(row, rowIndex) in rows" :key="'r'+rowIndex">
                <tr>
                    <template x-for="(cell, col) in row" :key="rowIndex+'-'+col">
                        <td class="border border-zinc-200 p-1">
                            <input type="text" class="input input-sm w-full" x-model="rows[rowIndex][col]" @change="sync()" :aria-label="@js(__('Cell'))">
                        </td>
                    </template>
                    <td class="border border-zinc-200 p-1">
                        <button type="button" class="icon-btn hover:text-red-600" @click="removeRow(rowIndex)" :aria-label="@js(__('Remove row'))"><x-crom::icon name="x" class="h-4 w-4" /></button>
                    </td>
                </tr>
            </template>
        </tbody>
    </table>
    <button type="button" class="btn btn-ghost btn-sm mt-2" x-show="canAddRow" @click="addRow()">
        <x-crom::icon name="plus" class="h-4 w-4" /> {{ __('Add row') }}
    </button>
</div>
