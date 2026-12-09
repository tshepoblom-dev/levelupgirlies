<x-admin::layouts>
    <x-slot:title>
        @lang('admin::app.catalog.products.bulk-edit.title')
    </x-slot>

    <v-bulk-edit>
        <div class="flex items-center justify-between gap-4">
            <p class="text-xl font-bold text-gray-800 dark:text-white">
                @lang('admin::app.catalog.products.bulk-edit.title')
            </p>
        </div>

        <div class="mt-3.5">
            <x-admin::shimmer.datagrid />
        </div>
    </v-bulk-edit>

    @push('styles')
        <style>
            .bulk-grid { --be-cell-h: 44px; }
            .bulk-grid table { border-collapse: separate; border-spacing: 0; table-layout: fixed; }
            .bulk-grid th, .bulk-grid td { border-right: 1px solid rgb(229 231 235); border-bottom: 1px solid rgb(229 231 235); height: var(--be-cell-h); }
            .dark .bulk-grid th, .dark .bulk-grid td { border-color: rgb(31 41 55); }
            .bulk-grid thead th { position: sticky; top: 0; z-index: 3; }
            .bulk-grid .be-sticky { position: sticky; z-index: 2; }
            .bulk-grid thead th.be-sticky { z-index: 4; }
            .bulk-grid td { position: relative; padding: 0 8px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; cursor: cell; user-select: none; }
            .bulk-grid td.be-dirty { background: #FBEDE9; }
            .dark .bulk-grid td.be-dirty { background: rgba(244, 225, 220, .14); }
            .bulk-grid td.be-in-range { background: rgba(37, 99, 235, .08); }
            .bulk-grid td.be-dirty.be-in-range { background: #F3DDD6; }
            .bulk-grid td.be-active { outline: 2px solid #2563EB; outline-offset: -2px; z-index: 1; }
            .bulk-grid td.be-error { box-shadow: inset 0 0 0 2px #DC2626; }
            .bulk-grid td.be-locked { background: repeating-linear-gradient(135deg, transparent 0 6px, rgba(156, 163, 175, .12) 6px 12px); color: #9CA3AF; cursor: not-allowed; }
            .bulk-grid tr.be-saved td { animation: be-saved 1.6s ease-out; }
            .bulk-grid tr.be-row-error td:first-child { box-shadow: inset 3px 0 0 #DC2626; }
            .bulk-grid td.be-drop-target { box-shadow: inset 0 0 0 3px #2563EB; background: rgba(37, 99, 235, .12); }
            .bulk-grid .be-editor { position: absolute; inset: 0; width: 100%; height: 100%; padding: 0 8px; border: 0; outline: 2px solid #2563EB; outline-offset: -2px; font: inherit; background: #fff; z-index: 5; }
            .dark .bulk-grid .be-editor { background: rgb(17 24 39); color: #fff; }
            .bulk-grid textarea.be-editor { position: fixed; inset: auto; height: 150px; width: 380px; padding: 8px; resize: both; box-shadow: 0 10px 30px rgba(0, 0, 0, .18); }
            .bulk-grid .be-resize { position: absolute; top: 0; right: -3px; width: 6px; height: 100%; cursor: col-resize; z-index: 5; }
            .bulk-grid .be-resize:hover { background: #2563EB; }
            .be-thumb { width: 32px; height: 32px; object-fit: cover; border-radius: 4px; border: 1px solid rgb(229 231 235); background: #F9FAFB; }
            .be-video-badge { display: inline-flex; align-items: center; gap: 2px; height: 20px; padding: 0 5px; border-radius: 10px; background: #111827; color: #fff; font-size: 11px; font-weight: 600; line-height: 1; }
            .be-drop-banner { position: fixed; inset: 0; z-index: 10050; pointer-events: none; border: 4px dashed #2563EB; background: rgba(37, 99, 235, .06); }
            @keyframes be-saved { 0% { background: #DCFCE7; } 100% { background: transparent; } }
        </style>
    @endpush

    @pushOnce('scripts')
        <script
            src="https://cdnjs.cloudflare.com/ajax/libs/tinymce/6.6.2/tinymce.min.js"
            crossorigin="anonymous"
            referrerpolicy="no-referrer"
        ></script>

        <script
            type="text/x-template"
            id="v-bulk-edit-template"
        >
            <div>
                <!-- Page header -->
                <div class="flex items-center justify-between gap-4 max-sm:flex-wrap">
                    <div class="grid gap-1">
                        <p class="text-xl font-bold text-gray-800 dark:text-white">
                            @lang('admin::app.catalog.products.bulk-edit.title')
                        </p>

                        <p class="max-w-3xl text-sm text-gray-600 dark:text-gray-300">
                            @lang('admin::app.catalog.products.bulk-edit.subtitle')
                        </p>
                    </div>

                    <div class="flex items-center gap-x-2.5">
                        <a
                            href="{{ route('admin.catalog.products.index') }}"
                            class="transparent-button hover:bg-gray-200 dark:text-white dark:hover:bg-gray-800"
                        >
                            @lang('admin::app.catalog.products.bulk-edit.back-btn')
                        </a>

                        <button
                            type="button"
                            class="secondary-button"
                            :disabled="! dirtyCount || isSaving"
                            @click="discardAll"
                        >
                            @lang('admin::app.catalog.products.bulk-edit.discard')
                        </button>

                        <button
                            type="button"
                            class="primary-button"
                            :disabled="! dirtyCount || isSaving"
                            @click="save"
                        >
                            <span v-if="isSaving">@lang('admin::app.catalog.products.bulk-edit.saving')</span>

                            <span v-else>
                                @lang('admin::app.catalog.products.bulk-edit.save')

                                <span
                                    class="ml-1 rounded-full bg-white/25 px-2 text-xs"
                                    v-if="dirtyCount"
                                    v-text="dirtyCount"
                                ></span>
                            </span>
                        </button>
                    </div>
                </div>

                <!-- Toolbar -->
                <div class="mt-3.5 flex flex-wrap items-center gap-2.5 rounded-t-lg border border-b-0 bg-white p-3 dark:border-gray-800 dark:bg-gray-900">
                    <input
                        type="text"
                        class="w-64 rounded-md border px-3 py-1.5 text-sm text-gray-700 transition-all hover:border-gray-400 focus:border-gray-400 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300"
                        placeholder="@lang('admin::app.catalog.products.bulk-edit.search')"
                        v-model="filters.search"
                    >

                    <select
                        class="rounded-md border px-2 py-1.5 text-sm text-gray-700 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300"
                        v-model="filters.status"
                    >
                        <option value="">@lang('admin::app.catalog.products.bulk-edit.all-statuses')</option>
                        <option value="1">@lang('admin::app.catalog.products.bulk-edit.enabled')</option>
                        <option value="0">@lang('admin::app.catalog.products.bulk-edit.disabled')</option>
                    </select>

                    <select
                        class="max-w-[220px] rounded-md border px-2 py-1.5 text-sm text-gray-700 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300"
                        v-model="filters.category_id"
                    >
                        <option value="">@lang('admin::app.catalog.products.bulk-edit.all-categories')</option>

                        <option
                            v-for="category in categories"
                            :value="category.id"
                            v-text="'  '.repeat(category.depth) + category.name"
                        ></option>
                    </select>

                    <select
                        class="rounded-md border px-2 py-1.5 text-sm text-gray-700 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300"
                        v-model="filters.type"
                    >
                        <option value="">@lang('admin::app.catalog.products.bulk-edit.all-types')</option>

                        <option
                            v-for="type in types"
                            :value="type.code"
                            v-text="type.name"
                        ></option>
                    </select>

                    <div class="flex items-center gap-1 ltr:ml-auto rtl:mr-auto">
                        <button
                            type="button"
                            class="rounded-md p-1.5 text-xl hover:bg-gray-100 disabled:opacity-40 dark:text-white dark:hover:bg-gray-800"
                            title="@lang('admin::app.catalog.products.bulk-edit.undo')"
                            :disabled="! history.length"
                            @click="undo"
                        >
                            &#8630;
                        </button>

                        <button
                            type="button"
                            class="rounded-md p-1.5 text-xl hover:bg-gray-100 disabled:opacity-40 dark:text-white dark:hover:bg-gray-800"
                            title="@lang('admin::app.catalog.products.bulk-edit.redo')"
                            :disabled="! future.length"
                            @click="redo"
                        >
                            &#8631;
                        </button>

                        <!-- Columns menu -->
                        <div class="relative">
                            <button
                                type="button"
                                class="secondary-button !px-3 !py-1.5"
                                @click="showColumnsMenu = ! showColumnsMenu"
                            >
                                @lang('admin::app.catalog.products.bulk-edit.columns-btn')
                            </button>

                            <div
                                class="absolute z-[20] mt-1 grid w-56 gap-1 rounded-md border bg-white p-2 shadow-lg dark:border-gray-800 dark:bg-gray-900 ltr:right-0 rtl:left-0"
                                v-if="showColumnsMenu"
                            >
                                <label
                                    class="flex cursor-pointer items-center gap-2 rounded px-2 py-1 text-sm text-gray-700 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800"
                                    v-for="column in columns.filter(column => column.key !== 'name')"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="! hidden.includes(column.key)"
                                        @change="toggleColumn(column.key)"
                                    >

                                    <span v-text="column.label"></span>
                                </label>
                            </div>
                        </div>

                        <span
                            class="cursor-help rounded-md px-2 py-1 text-sm text-gray-500 underline decoration-dotted dark:text-gray-400"
                            title="@lang('admin::app.catalog.products.bulk-edit.shortcuts-help')"
                        >
                            @lang('admin::app.catalog.products.bulk-edit.shortcuts')
                        </span>
                    </div>
                </div>

                <!-- Bulk actions for checked rows -->
                <div
                    class="flex flex-wrap items-center gap-2.5 border border-b-0 bg-blue-50 px-3 py-2 text-sm dark:border-gray-800 dark:bg-gray-950 dark:text-gray-300"
                    v-if="checked.length"
                >
                    <span
                        class="font-semibold text-gray-800 dark:text-white"
                        v-text="t('bulk.selected', { count: checked.length })"
                    ></span>

                    <button
                        type="button"
                        class="text-blue-600 hover:underline"
                        @click="checked = []"
                    >
                        @lang('admin::app.catalog.products.bulk-edit.bulk.clear')
                    </button>

                    <span class="h-5 border-l dark:border-gray-700"></span>

                    <!-- Set any field -->
                    <select
                        class="rounded-md border px-2 py-1 dark:border-gray-800 dark:bg-gray-900"
                        v-model="bulk.field"
                    >
                        <option value="">@lang('admin::app.catalog.products.bulk-edit.bulk.choose-field')</option>

                        <option
                            v-for="column in bulkColumns"
                            :value="column.key"
                            v-text="column.label"
                        ></option>
                    </select>

                    <template v-if="bulk.field">
                        <select
                            class="rounded-md border px-2 py-1 dark:border-gray-800 dark:bg-gray-900"
                            v-model="bulk.value"
                            v-if="column(bulk.field).type === 'bool'"
                        >
                            <option value="1">@lang('admin::app.catalog.products.bulk-edit.yes')</option>
                            <option value="0">@lang('admin::app.catalog.products.bulk-edit.no')</option>
                        </select>

                        <input
                            type="text"
                            class="w-48 rounded-md border px-2 py-1 dark:border-gray-800 dark:bg-gray-900"
                            placeholder="@lang('admin::app.catalog.products.bulk-edit.bulk.value')"
                            v-model="bulk.value"
                            v-else
                        >

                        <button
                            type="button"
                            class="secondary-button !px-3 !py-1"
                            @click="bulkSetField"
                        >
                            @lang('admin::app.catalog.products.bulk-edit.bulk.apply')
                        </button>
                    </template>

                    <span class="h-5 border-l dark:border-gray-700"></span>

                    <!-- Price adjustment -->
                    <span>@lang('admin::app.catalog.products.bulk-edit.bulk.adjust-price')</span>

                    <select
                        class="rounded-md border px-2 py-1 dark:border-gray-800 dark:bg-gray-900"
                        v-model="bulk.priceMode"
                    >
                        <option value="increase">@lang('admin::app.catalog.products.bulk-edit.bulk.increase')</option>
                        <option value="decrease">@lang('admin::app.catalog.products.bulk-edit.bulk.decrease')</option>
                    </select>

                    <input
                        type="text"
                        inputmode="decimal"
                        class="w-20 rounded-md border px-2 py-1 dark:border-gray-800 dark:bg-gray-900"
                        v-model="bulk.priceValue"
                    >

                    <select
                        class="rounded-md border px-2 py-1 dark:border-gray-800 dark:bg-gray-900"
                        v-model="bulk.priceUnit"
                    >
                        <option value="percent">@lang('admin::app.catalog.products.bulk-edit.bulk.percent')</option>
                        <option value="amount">@lang('admin::app.catalog.products.bulk-edit.bulk.amount')</option>
                    </select>

                    <button
                        type="button"
                        class="secondary-button !px-3 !py-1"
                        @click="bulkAdjustPrice"
                    >
                        @lang('admin::app.catalog.products.bulk-edit.bulk.apply')
                    </button>

                    <span class="h-5 border-l dark:border-gray-700"></span>

                    <!-- Categories -->
                    <select
                        class="max-w-[200px] rounded-md border px-2 py-1 dark:border-gray-800 dark:bg-gray-900"
                        v-model="bulk.categoryId"
                    >
                        <option value="">@lang('admin::app.catalog.products.bulk-edit.bulk.choose-category')</option>

                        <option
                            v-for="category in categories"
                            :value="category.id"
                            v-text="category.path"
                        ></option>
                    </select>

                    <button
                        type="button"
                        class="secondary-button !px-3 !py-1"
                        :disabled="! bulk.categoryId"
                        @click="bulkCategory(true)"
                    >
                        @lang('admin::app.catalog.products.bulk-edit.bulk.add-category')
                    </button>

                    <button
                        type="button"
                        class="secondary-button !px-3 !py-1"
                        :disabled="! bulk.categoryId"
                        @click="bulkCategory(false)"
                    >
                        @lang('admin::app.catalog.products.bulk-edit.bulk.remove-category')
                    </button>

                    <span class="h-5 border-l dark:border-gray-700"></span>

                    <button
                        type="button"
                        class="secondary-button !px-3 !py-1"
                        @click="bulkStatus(1)"
                    >
                        @lang('admin::app.catalog.products.bulk-edit.bulk.enable')
                    </button>

                    <button
                        type="button"
                        class="secondary-button !px-3 !py-1"
                        @click="bulkStatus(0)"
                    >
                        @lang('admin::app.catalog.products.bulk-edit.bulk.disable')
                    </button>
                </div>

                <!-- Grid -->
                <div
                    class="bulk-grid relative max-h-[calc(100vh-260px)] min-h-[300px] overflow-auto border bg-white text-sm text-gray-700 outline-none dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300"
                    tabindex="0"
                    ref="grid"
                    @keydown="onKeydown"
                    @scroll="onGridScroll"
                >
                    <table :style="{ width: tableWidth + 'px' }">
                        <colgroup>
                            <col style="width: 40px">

                            <col
                                v-for="column in visibleColumns"
                                :style="{ width: column.width + 'px' }"
                            >

                            <col style="width: 56px">
                        </colgroup>

                        <thead>
                            <tr class="bg-gray-50 text-xs font-semibold uppercase text-gray-600 dark:bg-gray-950 dark:text-gray-300">
                                <th
                                    class="be-sticky bg-gray-50 dark:bg-gray-950"
                                    style="left: 0"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="rows.length && checked.length === rows.length"
                                        @change="toggleAll"
                                    >
                                </th>

                                <th
                                    class="relative bg-gray-50 px-2 text-left dark:bg-gray-950"
                                    :class="{ 'be-sticky': column.sticky, 'cursor-pointer hover:text-gray-900 dark:hover:text-white': column.sortable }"
                                    :style="column.sticky ? { left: stickyLeft(column) + 'px' } : {}"
                                    v-for="column in visibleColumns"
                                    @click="column.sortable && sortBy(column.key)"
                                >
                                    <span v-text="column.label"></span>

                                    <span
                                        class="ml-1"
                                        v-if="filters.sort === column.sortKey"
                                        v-text="filters.order === 'asc' ? '▲' : '▼'"
                                    ></span>

                                    <span
                                        class="block truncate text-[10px] font-normal normal-case text-gray-400"
                                        v-if="column.key === 'qty' && inventorySource"
                                        v-text="t('stock-source', { source: inventorySource })"
                                    ></span>

                                    <span
                                        class="be-resize"
                                        @mousedown.stop.prevent="startResize(column, $event)"
                                        @click.stop
                                    ></span>
                                </th>

                                <th class="bg-gray-50 dark:bg-gray-950"></th>
                            </tr>
                        </thead>

                        <tbody>
                            <tr v-if="isLoading && ! rows.length">
                                <td
                                    class="!cursor-default py-10 text-center text-gray-500"
                                    :colspan="visibleColumns.length + 2"
                                >
                                    @lang('admin::app.catalog.products.bulk-edit.loading')
                                </td>
                            </tr>

                            <tr v-else-if="! rows.length">
                                <td
                                    class="!cursor-default py-10 text-center text-gray-500"
                                    :colspan="visibleColumns.length + 2"
                                >
                                    @lang('admin::app.catalog.products.bulk-edit.empty')
                                </td>
                            </tr>

                            <tr
                                v-for="(row, r) in rows"
                                :key="row.id"
                                :class="{ 'be-saved': savedFlash[row.id], 'be-row-error': errors[row.id], 'opacity-60': isLoading }"
                            >
                                <td
                                    class="be-sticky !cursor-default bg-white text-center dark:bg-gray-900"
                                    style="left: 0"
                                    :title="rowError(row)"
                                >
                                    <input
                                        type="checkbox"
                                        :value="row.id"
                                        v-model="checked"
                                    >
                                </td>

                                <td
                                    v-for="(column, c) in visibleColumns"
                                    :key="column.key"
                                    :data-cell="r + '-' + c"
                                    :data-image-cell="column.type === 'images' ? row.id : null"
                                    :class="cellClasses(row, r, column, c)"
                                    :style="column.sticky ? { left: stickyLeft(column) + 'px' } : {}"
                                    :title="cellTitle(row, column)"
                                    @mousedown="onCellMouseDown(r, c, $event)"
                                    @mouseenter="onCellMouseEnter(r, c)"
                                    @dblclick="beginEdit(r, c)"
                                >
                                    <!-- Inline editor -->
                                    <template v-if="editor && editor.r === r && editor.c === c">
                                        <textarea
                                            class="be-editor"
                                            ref="editorInput"
                                            :style="editor.style"
                                            v-model="editor.value"
                                            v-if="editor.multiline"
                                            @keydown="onEditorKeydown"
                                            @blur="commitEdit(0, 0)"
                                            @mousedown.stop
                                        ></textarea>

                                        <input
                                            type="text"
                                            class="be-editor"
                                            ref="editorInput"
                                            :class="{ 'text-right': ['money', 'number', 'int'].includes(column.type) }"
                                            v-model="editor.value"
                                            v-else
                                            @keydown="onEditorKeydown"
                                            @blur="commitEdit(0, 0)"
                                            @mousedown.stop
                                        >
                                    </template>

                                    <!-- Pictures -->
                                    <div
                                        class="flex items-center gap-1"
                                        v-else-if="column.type === 'images'"
                                        @click="openImages(row)"
                                    >
                                        <template v-if="row.images.length">
                                            <img
                                                class="be-thumb"
                                                loading="lazy"
                                                v-for="image in row.images.slice(0, 3)"
                                                :src="image.thumb"
                                                :key="image.id"
                                            >

                                            <span
                                                class="text-xs text-gray-500"
                                                v-if="row.images.length > 3"
                                                v-text="'+' + (row.images.length - 3)"
                                            ></span>
                                        </template>

                                        <span
                                            class="text-xs text-gray-400"
                                            v-else
                                        >
                                            <span class="icon-image text-xl"></span>
                                        </span>

                                        <span
                                            class="be-video-badge"
                                            v-if="row.videos?.length"
                                            :title="t('images.video-count', { count: row.videos.length })"
                                        >
                                            <span class="icon-play text-sm"></span>
                                            <span v-text="row.videos.length"></span>
                                        </span>
                                    </div>

                                    <!-- Yes / no -->
                                    <div
                                        class="flex justify-center"
                                        v-else-if="column.type === 'bool'"
                                    >
                                        <span
                                            class="inline-flex h-5 w-9 items-center rounded-full p-0.5 transition-colors"
                                            :class="Number(value(row, column.key)) ? 'bg-blue-600' : 'bg-gray-300 dark:bg-gray-700'"
                                            @mousedown.stop="onToggleClick(r, c, $event)"
                                        >
                                            <span
                                                class="h-4 w-4 rounded-full bg-white shadow transition-transform"
                                                :class="Number(value(row, column.key)) ? 'translate-x-4' : ''"
                                            ></span>
                                        </span>
                                    </div>

                                    <!-- Categories -->
                                    <div
                                        class="flex items-center gap-1 overflow-hidden"
                                        v-else-if="column.type === 'categories'"
                                    >
                                        <span
                                            class="truncate rounded bg-gray-100 px-1.5 py-0.5 text-xs dark:bg-gray-800"
                                            v-for="name in categoryNames(value(row, column.key)).slice(0, 2)"
                                            v-text="name"
                                        ></span>

                                        <span
                                            class="text-xs text-gray-500"
                                            v-if="(value(row, column.key) || []).length > 2"
                                            v-text="'+' + ((value(row, column.key) || []).length - 2)"
                                        ></span>
                                    </div>

                                    <!-- Text, numbers -->
                                    <span
                                        class="block truncate"
                                        :class="{ 'text-right tabular-nums': ['money', 'number', 'int'].includes(column.type), 'font-medium text-gray-900 dark:text-white': column.key === 'name' }"
                                        v-else
                                        v-text="display(row, column)"
                                    ></span>
                                </td>

                                <td class="!cursor-default text-center">
                                    <a
                                        class="icon-edit inline-block rounded-md p-1 text-xl hover:bg-gray-200 dark:hover:bg-gray-800"
                                        :href="row.edit_url"
                                        target="_blank"
                                        title="@lang('admin::app.catalog.products.bulk-edit.open-product')"
                                    ></a>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Footer / pagination -->
                <div class="flex flex-wrap items-center justify-between gap-2.5 rounded-b-lg border border-t-0 bg-white px-3 py-2 text-sm text-gray-600 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300">
                    <span
                        :class="dirtyCount ? 'font-semibold text-amber-700 dark:text-amber-400' : ''"
                        v-text="dirtyCount ? t('unsaved', { count: dirtyCount }) : lang['no-changes']"
                    ></span>

                    <div class="flex items-center gap-2.5">
                        <span v-text="t('showing', { from: meta.total ? (meta.current_page - 1) * meta.per_page + 1 : 0, to: Math.min(meta.current_page * meta.per_page, meta.total), total: meta.total })"></span>

                        <label class="flex items-center gap-1">
                            @lang('admin::app.catalog.products.bulk-edit.per-page')

                            <select
                                class="rounded-md border px-1 py-0.5 dark:border-gray-800 dark:bg-gray-900"
                                v-model.number="filters.per_page"
                            >
                                <option :value="25">25</option>
                                <option :value="50">50</option>
                                <option :value="100">100</option>
                                <option :value="200">200</option>
                            </select>
                        </label>

                        <button
                            type="button"
                            class="secondary-button !px-3 !py-1"
                            :disabled="meta.current_page <= 1 || isLoading"
                            @click="goToPage(meta.current_page - 1)"
                        >
                            @lang('admin::app.catalog.products.bulk-edit.prev')
                        </button>

                        <span v-text="meta.current_page + ' / ' + meta.last_page"></span>

                        <button
                            type="button"
                            class="secondary-button !px-3 !py-1"
                            :disabled="meta.current_page >= meta.last_page || isLoading"
                            @click="goToPage(meta.current_page + 1)"
                        >
                            @lang('admin::app.catalog.products.bulk-edit.next')
                        </button>
                    </div>
                </div>

                <!-- Category picker popover -->
                <div
                    class="fixed z-[10003] grid w-80 gap-2 rounded-lg border bg-white p-3 shadow-xl dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300"
                    ref="popover"
                    :style="popover.style"
                    v-if="popover"
                    @keydown.esc.stop="closePopover(false)"
                >
                    <input
                        type="text"
                        class="w-full rounded-md border px-2 py-1.5 text-sm dark:border-gray-800 dark:bg-gray-900"
                        placeholder="@lang('admin::app.catalog.products.bulk-edit.categories.search')"
                        ref="popoverSearch"
                        v-model="popover.search"
                        @keydown.enter.prevent="closePopover(true)"
                    >

                    <div class="max-h-64 overflow-auto">
                        <label
                            class="flex cursor-pointer items-center gap-2 rounded px-1 py-1 text-sm hover:bg-gray-100 dark:hover:bg-gray-800"
                            v-for="category in filteredCategories"
                            :style="{ paddingInlineStart: (popover.search ? 4 : 4 + category.depth * 16) + 'px' }"
                        >
                            <input
                                type="checkbox"
                                :value="category.id"
                                v-model="popover.selected"
                            >

                            <span v-text="popover.search ? category.path : category.name"></span>
                        </label>

                        <p
                            class="p-2 text-sm text-gray-500"
                            v-if="! filteredCategories.length"
                        >
                            @lang('admin::app.catalog.products.bulk-edit.categories.none')
                        </p>
                    </div>

                    <div class="flex justify-end gap-2">
                        <button
                            type="button"
                            class="transparent-button !px-3 !py-1 hover:bg-gray-200 dark:hover:bg-gray-800"
                            @click="closePopover(false)"
                        >
                            @lang('admin::app.catalog.products.bulk-edit.categories.cancel')
                        </button>

                        <button
                            type="button"
                            class="primary-button !px-3 !py-1"
                            @click="closePopover(true)"
                        >
                            @lang('admin::app.catalog.products.bulk-edit.categories.done')
                        </button>
                    </div>
                </div>

                <!-- Pictures drawer -->
                <x-admin::drawer
                    ref="imageDrawer"
                    width="720px"
                    @close="onImageDrawerClose"
                >
                    <x-slot:header>
                        <p
                            class="pr-10 text-lg font-bold text-gray-800 dark:text-white"
                            v-text="imageDrawer.row ? t('images.title', { name: imageDrawer.row.name || imageDrawer.row.sku }) : ''"
                        ></p>

                        <p class="text-sm text-gray-600 dark:text-gray-300">
                            @lang('admin::app.catalog.products.bulk-edit.images.note')
                        </p>
                    </x-slot>

                    <x-slot:content>
                        <form
                            ref="imageForm"
                            @submit.prevent
                            v-if="imageDrawer.row"
                        >
                            <v-media-images
                                name="images[files]"
                                ref="media"
                                :key="imageDrawer.key"
                                :allow-multiple="true"
                                :show-placeholders="false"
                                :uploaded-images="imageDrawer.uploaded"
                                :errors="{}"
                            ></v-media-images>

                            <div class="mt-6 border-t pt-4">
                                <p class="text-base font-semibold text-gray-800 dark:text-white">
                                    @lang('admin::app.catalog.products.bulk-edit.images.videos-title')
                                </p>

                                <p class="mb-3 text-xs font-medium text-gray-500 dark:text-gray-300">
                                    @lang('admin::app.catalog.products.bulk-edit.images.videos-note', ['size' => core()->getConfigData('catalog.products.attribute.file_attribute_upload_size') ?: '2048'])
                                </p>

                                <v-media-videos
                                    name="videos[files]"
                                    ref="videoMedia"
                                    :key="imageDrawer.key"
                                    :allow-multiple="true"
                                    :uploaded-videos="imageDrawer.videos"
                                    :errors="{}"
                                ></v-media-videos>
                            </div>
                        </form>
                    </x-slot>

                    <x-slot:footer>
                        <div class="flex items-center justify-between gap-2.5 px-3">
                            <div class="flex gap-2">
                                <button
                                    type="button"
                                    class="secondary-button"
                                    :disabled="! imageDrawerNeighbour(-1)"
                                    @click="stepImages(-1)"
                                >
                                    @lang('admin::app.catalog.products.bulk-edit.images.prev')
                                </button>

                                <button
                                    type="button"
                                    class="secondary-button"
                                    :disabled="! imageDrawerNeighbour(1)"
                                    @click="stepImages(1)"
                                >
                                    @lang('admin::app.catalog.products.bulk-edit.images.next')
                                </button>
                            </div>

                            <button
                                type="button"
                                class="primary-button"
                                :disabled="imageDrawer.isSaving"
                                @click="saveImages"
                            >
                                <span v-if="imageDrawer.isSaving">@lang('admin::app.catalog.products.bulk-edit.images.saving')</span>
                                <span v-else>@lang('admin::app.catalog.products.bulk-edit.images.save')</span>
                            </button>
                        </div>
                    </x-slot>
                </x-admin::drawer>

                <!-- Rich text drawer -->
                <x-admin::drawer
                    ref="richDrawer"
                    width="860px"
                    @close="onRichDrawerClose"
                >
                    <x-slot:header>
                        <p
                            class="pr-10 text-lg font-bold text-gray-800 dark:text-white"
                            v-text="richDrawer.row ? t('description.title', { field: column(richDrawer.key).label, name: richDrawer.row.name || richDrawer.row.sku }) : ''"
                        ></p>

                        <p class="text-sm text-gray-600 dark:text-gray-300">
                            @lang('admin::app.catalog.products.bulk-edit.description.note')
                        </p>
                    </x-slot>

                    <x-slot:content>
                        <textarea
                            id="bulk-edit-rich-editor"
                            class="h-[420px] w-full rounded-md border p-2 text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300"
                            v-model="richDrawer.value"
                            v-if="richDrawer.row"
                        ></textarea>
                    </x-slot>

                    <x-slot:footer>
                        <div class="flex justify-end gap-2.5 px-3">
                            <button
                                type="button"
                                class="secondary-button"
                                @click="$refs.richDrawer.close()"
                            >
                                @lang('admin::app.catalog.products.bulk-edit.description.cancel')
                            </button>

                            <button
                                type="button"
                                class="primary-button"
                                @click="applyRich"
                            >
                                @lang('admin::app.catalog.products.bulk-edit.description.apply')
                            </button>
                        </div>
                    </x-slot>
                </x-admin::drawer>

                <!-- SKU photo matching drawer -->
                <x-admin::drawer
                    ref="matchDrawer"
                    width="760px"
                >
                    <x-slot:header>
                        <p class="pr-10 text-lg font-bold text-gray-800 dark:text-white">
                            @lang('admin::app.catalog.products.bulk-edit.images.match-title')
                        </p>

                        <p class="text-sm text-gray-600 dark:text-gray-300">
                            @lang('admin::app.catalog.products.bulk-edit.images.match-help')
                        </p>
                    </x-slot>

                    <x-slot:content>
                        <div class="grid gap-4 text-sm text-gray-700 dark:text-gray-300">
                            <div v-if="match.matched.length">
                                <p class="mb-2 font-semibold text-gray-800 dark:text-white">
                                    @lang('admin::app.catalog.products.bulk-edit.images.matched')
                                    (<span v-text="match.matched.length"></span>)
                                </p>

                                <table class="w-full text-left">
                                    <thead>
                                        <tr class="border-b text-xs uppercase text-gray-500 dark:border-gray-800">
                                            <th class="py-1.5">@lang('admin::app.catalog.products.bulk-edit.images.file')</th>
                                            <th class="py-1.5">@lang('admin::app.catalog.products.bulk-edit.images.product')</th>
                                            <th class="py-1.5 text-center">@lang('admin::app.catalog.products.bulk-edit.images.order')</th>
                                            <th class="py-1.5 text-center">@lang('admin::app.catalog.products.bulk-edit.images.current')</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        <tr
                                            class="border-b dark:border-gray-800"
                                            v-for="item in match.matched"
                                        >
                                            <td class="py-1.5 pr-2">
                                                <div class="flex items-center gap-2">
                                                    <img
                                                        class="be-thumb"
                                                        :src="match.previews[item.index]"
                                                        v-if="match.previews[item.index]"
                                                    >

                                                    <span
                                                        class="break-all"
                                                        v-text="item.file"
                                                    ></span>
                                                </div>
                                            </td>

                                            <td class="py-1.5 pr-2">
                                                <p
                                                    class="font-medium text-gray-800 dark:text-white"
                                                    v-text="item.name"
                                                ></p>

                                                <p
                                                    class="text-xs text-gray-500"
                                                    v-text="item.sku"
                                                ></p>
                                            </td>

                                            <td
                                                class="py-1.5 text-center"
                                                v-text="item.position || 1"
                                            ></td>

                                            <td
                                                class="py-1.5 text-center"
                                                v-text="item.current_images"
                                            ></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <div v-if="match.unmatched.length">
                                <p class="mb-1 font-semibold text-red-600">
                                    @lang('admin::app.catalog.products.bulk-edit.images.unmatched')
                                    (<span v-text="match.unmatched.length"></span>)
                                </p>

                                <p
                                    class="break-all text-red-600"
                                    v-text="match.unmatched.join(', ')"
                                ></p>
                            </div>

                            <div class="grid gap-1.5">
                                <p class="font-semibold text-gray-800 dark:text-white">
                                    @lang('admin::app.catalog.products.bulk-edit.images.mode')
                                </p>

                                <label class="flex cursor-pointer items-center gap-2">
                                    <input
                                        type="radio"
                                        value="append"
                                        v-model="match.mode"
                                    >

                                    @lang('admin::app.catalog.products.bulk-edit.images.mode-append')
                                </label>

                                <label class="flex cursor-pointer items-center gap-2">
                                    <input
                                        type="radio"
                                        value="replace"
                                        v-model="match.mode"
                                    >

                                    @lang('admin::app.catalog.products.bulk-edit.images.mode-replace')
                                </label>
                            </div>
                        </div>
                    </x-slot>

                    <x-slot:footer>
                        <div class="flex justify-end px-3">
                            <button
                                type="button"
                                class="primary-button"
                                :disabled="match.isUploading || ! match.matched.length"
                                @click="confirmMatch"
                            >
                                <span v-if="match.isUploading">@lang('admin::app.catalog.products.bulk-edit.images.uploading')</span>
                                <span
                                    v-else
                                    v-text="t('images.confirm', { count: match.matched.length })"
                                ></span>
                            </button>
                        </div>
                    </x-slot>
                </x-admin::drawer>

                <!-- Drag & drop hint -->
                <div
                    class="be-drop-banner"
                    v-if="dragging"
                >
                    <p class="mx-auto mt-6 w-fit max-w-2xl rounded-lg bg-blue-600 px-4 py-3 text-center text-sm font-semibold text-white shadow-lg">
                        @lang('admin::app.catalog.products.bulk-edit.images.drop-hint')
                    </p>
                </div>

                <!-- Loads the media component's scripts; never rendered. -->
                <template v-if="false">
                    <x-admin::media.images name="bulk_edit_unused" />

                    <x-admin::media.videos name="bulk_edit_unused_videos" />
                </template>
            </div>
        </script>

        <script type="module">
            const BULK_LANG = @json(trans('admin::app.catalog.products.bulk-edit'));

            const BULK_COLUMNS = [
                { key: 'images', type: 'images', width: 130, sticky: true },
                { key: 'name', type: 'text', width: 260, sticky: true, sortable: true, sortKey: 'name' },
                { key: 'sku', type: 'text', width: 180, sortable: true, sortKey: 'sku' },
                { key: 'price', type: 'money', width: 110, sortable: true, sortKey: 'price' },
                { key: 'special_price', type: 'money', width: 120 },
                { key: 'qty', type: 'int', width: 100 },
                { key: 'status', type: 'bool', width: 90, sortable: true, sortKey: 'status' },
                { key: 'category_ids', type: 'categories', width: 230 },
                { key: 'new', type: 'bool', width: 70 },
                { key: 'featured', type: 'bool', width: 90 },
                { key: 'visible_individually', type: 'bool', width: 80 },
                { key: 'short_description', type: 'longtext', width: 260 },
                { key: 'description', type: 'rich', width: 240 },
                { key: 'url_key', type: 'text', width: 220 },
                { key: 'meta_title', type: 'text', width: 220 },
                { key: 'meta_description', type: 'longtext', width: 260 },
                { key: 'weight', type: 'number', width: 90 },
            ];

            const STORAGE_KEY = 'bagisto.admin.bulk-edit.layout';

            app.component('v-bulk-edit', {
                template: '#v-bulk-edit-template',

                data() {
                    const layout = this.readLayout();

                    return {
                        lang: BULK_LANG,

                        categories: @json($categories),

                        types: @json($types),

                        inventorySource: @json($inventorySource?->name),

                        columns: BULK_COLUMNS.map(column => ({
                            ...column,
                            label: BULK_LANG.columns[column.key],
                            width: layout.widths?.[column.key] ?? column.width,
                        })),

                        hidden: layout.hidden ?? [],

                        rows: [],

                        cache: {},

                        meta: { current_page: 1, last_page: 1, per_page: 50, total: 0 },

                        filters: {
                            search: '',
                            status: '',
                            category_id: '',
                            type: '',
                            per_page: layout.perPage ?? 50,
                            sort: 'product_id',
                            order: 'desc',
                        },

                        isLoading: false,

                        isSaving: false,

                        edits: {},

                        errors: {},

                        history: [],

                        future: [],

                        active: { r: 0, c: 0 },

                        anchor: { r: 0, c: 0 },

                        isSelecting: false,

                        editor: null,

                        checked: [],

                        savedFlash: {},

                        popover: null,

                        bulk: {
                            field: '',
                            value: '',
                            priceMode: 'increase',
                            priceUnit: 'percent',
                            priceValue: '',
                            categoryId: '',
                        },

                        imageDrawer: { row: null, uploaded: [], videos: [], key: 0, isSaving: false, initial: '', initialVideos: '' },

                        richDrawer: { row: null, key: 'description', value: '' },

                        match: { files: [], previews: {}, matched: [], unmatched: [], mode: 'append', isUploading: false },

                        dragging: false,

                        dragDepth: 0,

                        dropRowId: null,

                        showColumnsMenu: false,

                        resizing: null,

                        loadTimer: null,

                        requestId: 0,
                    };
                },

                computed: {
                    visibleColumns() {
                        return this.columns.filter(column => ! this.hidden.includes(column.key));
                    },

                    tableWidth() {
                        return 40 + 56 + this.visibleColumns.reduce((sum, column) => sum + column.width, 0);
                    },

                    dirtyCount() {
                        return Object.values(this.edits).reduce((sum, fields) => sum + Object.keys(fields).length, 0);
                    },

                    range() {
                        return {
                            r1: Math.min(this.anchor.r, this.active.r),
                            r2: Math.max(this.anchor.r, this.active.r),
                            c1: Math.min(this.anchor.c, this.active.c),
                            c2: Math.max(this.anchor.c, this.active.c),
                        };
                    },

                    categoryById() {
                        return Object.fromEntries(this.categories.map(category => [category.id, category]));
                    },

                    filteredCategories() {
                        const term = (this.popover?.search || '').trim().toLowerCase();

                        if (! term) {
                            return this.categories;
                        }

                        return this.categories.filter(category => category.path.toLowerCase().includes(term));
                    },

                    bulkColumns() {
                        return this.columns.filter(column => ! ['images', 'categories', 'rich'].includes(column.type));
                    },
                },

                watch: {
                    'filters.search'() {
                        clearTimeout(this.loadTimer);

                        this.loadTimer = setTimeout(() => this.load(1), 350);
                    },

                    'filters.status'() { this.load(1); },

                    'filters.category_id'() { this.load(1); },

                    'filters.type'() { this.load(1); },

                    'filters.per_page'() {
                        this.saveLayout();

                        this.load(1);
                    },
                },

                mounted() {
                    this.load(1);

                    this.listeners = {
                        mouseup: () => { this.isSelecting = false; },
                        mousedown: (event) => this.onDocumentMouseDown(event),
                        mousemove: (event) => this.onResizeMove(event),
                        paste: (event) => this.onPaste(event),
                        beforeunload: (event) => this.onBeforeUnload(event),
                        dragenter: (event) => this.onDragEnter(event),
                        dragover: (event) => this.onDragOver(event),
                        dragleave: (event) => this.onDragLeave(event),
                        drop: (event) => this.onDrop(event),
                    };

                    Object.entries(this.listeners).forEach(([name, handler]) => window.addEventListener(name, handler));
                },

                beforeUnmount() {
                    Object.entries(this.listeners).forEach(([name, handler]) => window.removeEventListener(name, handler));
                },

                methods: {
                    /* ---------------------------------------------------------
                     | Helpers
                     * ------------------------------------------------------- */

                    t(key, params = {}) {
                        let text = key.split('.').reduce((node, part) => node?.[part], this.lang) ?? key;

                        Object.entries(params).forEach(([name, value]) => {
                            text = text.replaceAll(':' + name, value);
                        });

                        return text;
                    },

                    flash(type, message) {
                        this.$emitter.emit('add-flash', { type, message });
                    },

                    column(key) {
                        return this.columns.find(column => column.key === key);
                    },

                    readLayout() {
                        try {
                            return JSON.parse(localStorage.getItem(STORAGE_KEY)) || {};
                        } catch (error) {
                            return {};
                        }
                    },

                    saveLayout() {
                        localStorage.setItem(STORAGE_KEY, JSON.stringify({
                            hidden: this.hidden,
                            perPage: this.filters.per_page,
                            widths: Object.fromEntries(this.columns.map(column => [column.key, column.width])),
                        }));
                    },

                    toggleColumn(key) {
                        this.hidden = this.hidden.includes(key)
                            ? this.hidden.filter(item => item !== key)
                            : [...this.hidden, key];

                        this.active = { r: this.active.r, c: Math.min(this.active.c, this.visibleColumns.length - 1) };

                        this.anchor = { ...this.active };

                        this.saveLayout();
                    },

                    stickyLeft(column) {
                        let left = 40;

                        for (const item of this.visibleColumns) {
                            if (item.key === column.key) {
                                break;
                            }

                            if (item.sticky) {
                                left += item.width;
                            }
                        }

                        return left;
                    },

                    stripTags(html) {
                        const div = document.createElement('div');

                        div.innerHTML = html ?? '';

                        return (div.textContent || '').replace(/\s+/g, ' ').trim();
                    },

                    escapeHtml(text) {
                        const div = document.createElement('div');

                        div.textContent = text;

                        return div.innerHTML;
                    },

                    /**
                     * Normalise any typed or pasted number: "R 1 299,00" → "1299".
                     * Unparseable input is returned as typed so the server can flag it.
                     */
                    parseNumber(input) {
                        const raw = String(input ?? '').trim();

                        if (raw === '') {
                            return '';
                        }

                        let text = raw.replace(/[^\d.,\-]/g, '');

                        const comma = text.lastIndexOf(',');

                        const dot = text.lastIndexOf('.');

                        if (comma > -1 && dot > -1) {
                            text = comma > dot
                                ? text.replace(/\./g, '').replace(',', '.')
                                : text.replace(/,/g, '');
                        } else if (comma > -1) {
                            text = /^-?\d+,\d{1,2}$/.test(text) ? text.replace(',', '.') : text.replace(/,/g, '');
                        }

                        return text === '' || isNaN(Number(text)) ? raw : String(Number(text));
                    },

                    parseBool(input) {
                        const text = String(input ?? '').trim().toLowerCase();

                        if (['1', 'yes', 'y', 'true', 'on', 'enabled', 'active', this.lang.yes.toLowerCase(), this.lang.enabled.toLowerCase()].includes(text)) {
                            return 1;
                        }

                        if (['0', 'no', 'n', 'false', 'off', 'disabled', 'inactive', '', this.lang.no.toLowerCase(), this.lang.disabled.toLowerCase()].includes(text)) {
                            return 0;
                        }

                        return undefined;
                    },

                    /**
                     * Turn text (typed in the bulk bar or pasted) into a cell value.
                     * Returns undefined when the text can't be used for this column.
                     */
                    fromText(column, text, unknown = []) {
                        switch (column.type) {
                            case 'money':
                            case 'number':
                            case 'int':
                                return this.parseNumber(text);

                            case 'bool':
                                return this.parseBool(text);

                            case 'categories': {
                                const ids = [];

                                String(text ?? '').split(/[;|\n]|,(?!\d)/).map(part => part.trim()).filter(Boolean).forEach(part => {
                                    const needle = part.toLowerCase();

                                    const category = this.categories.find(item => item.path.toLowerCase() === needle)
                                        || this.categories.find(item => item.name.toLowerCase() === needle)
                                        || (/^\d+$/.test(part) ? this.categoryById[part] : null);

                                    category ? ids.push(category.id) : unknown.push(part);
                                });

                                return [...new Set(ids)];
                            }

                            case 'images':
                                return undefined;

                            case 'rich':
                            case 'longtext':
                                if (['short_description', 'description'].includes(column.key) && text && ! /<[a-z][\s\S]*>/i.test(text)) {
                                    return String(text).split(/\n{2,}/).map(part => '<p>' + this.escapeHtml(part).replace(/\n/g, '<br>') + '</p>').join('');
                                }

                                return text ?? '';

                            default:
                                return text ?? '';
                        }
                    },

                    toText(row, column) {
                        const value = this.value(row, column.key);

                        switch (column.type) {
                            case 'bool':
                                return Number(value) ? this.lang.yes : this.lang.no;

                            case 'categories':
                                return this.categoryNames(value).join('; ');

                            case 'images':
                                return row.images.map(image => image.url).join(' ');

                            default:
                                return value ?? '';
                        }
                    },

                    display(row, column) {
                        const value = this.value(row, column.key);

                        if (value === null || value === undefined || value === '') {
                            return '';
                        }

                        if (column.type === 'money' && ! isNaN(Number(value))) {
                            return Number(value).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                        }

                        if (['rich', 'longtext'].includes(column.type)) {
                            return this.stripTags(value).slice(0, 200);
                        }

                        return String(value);
                    },

                    categoryNames(ids) {
                        return (ids || []).map(id => this.categoryById[id]?.name ?? '#' + id);
                    },

                    same(column, a, b) {
                        if (column.type === 'categories') {
                            const norm = list => [...(list || [])].map(Number).sort((x, y) => x - y).join(',');

                            return norm(a) === norm(b);
                        }

                        const left = a === null || a === undefined ? '' : String(a);

                        const right = b === null || b === undefined ? '' : String(b);

                        if (['money', 'number', 'int', 'bool'].includes(column.type) && left !== '' && right !== '' && ! isNaN(Number(left)) && ! isNaN(Number(right))) {
                            return Number(left) === Number(right);
                        }

                        return left === right;
                    },

                    /* ---------------------------------------------------------
                     | Values, edits and history
                     * ------------------------------------------------------- */

                    value(row, key) {
                        const edits = this.edits[row.id];

                        return edits && key in edits ? edits[key] : row[key];
                    },

                    isDirty(row, key) {
                        return !! this.edits[row.id] && key in this.edits[row.id];
                    },

                    isLocked(row, column) {
                        return column.type !== 'images' && (row.locked || []).includes(column.key);
                    },

                    cellError(row, key) {
                        return this.errors[row.id]?.[key]?.[0] ?? null;
                    },

                    rowError(row) {
                        return this.errors[row.id]?._row?.[0] ?? null;
                    },

                    cellTitle(row, column) {
                        if (this.cellError(row, column.key)) {
                            return this.cellError(row, column.key);
                        }

                        if (this.isLocked(row, column)) {
                            return this.lang.locked;
                        }

                        if (['text', 'longtext', 'rich'].includes(column.type)) {
                            return this.display(row, column);
                        }

                        return null;
                    },

                    cellClasses(row, r, column, c) {
                        const { r1, r2, c1, c2 } = this.range;

                        const inRange = r >= r1 && r <= r2 && c >= c1 && c <= c2;

                        return {
                            'be-sticky bg-white dark:bg-gray-900': column.sticky,
                            'be-dirty': this.isDirty(row, column.key),
                            'be-in-range': inRange && (r1 !== r2 || c1 !== c2),
                            'be-active': this.active.r === r && this.active.c === c && ! (this.editor && this.editor.r === r && this.editor.c === c),
                            'be-error': !! this.cellError(row, column.key),
                            'be-locked': this.isLocked(row, column),
                            'be-drop-target': column.type === 'images' && this.dropRowId === row.id,
                        };
                    },

                    setValue(id, key, value) {
                        const row = this.cache[id];

                        const column = this.column(key);

                        if (this.errors[id]?.[key]) {
                            delete this.errors[id][key];

                            if (! Object.keys(this.errors[id]).filter(field => field !== '_row').length) {
                                delete this.errors[id];
                            }
                        }

                        if (this.same(column, value, row[key])) {
                            if (this.edits[id]) {
                                delete this.edits[id][key];

                                if (! Object.keys(this.edits[id]).length) {
                                    delete this.edits[id];
                                }
                            }

                            return;
                        }

                        if (! this.edits[id]) {
                            this.edits[id] = {};
                        }

                        this.edits[id][key] = value;
                    },

                    /**
                     * Apply [{id, key, value}] as one undoable step.
                     */
                    applyChanges(changes) {
                        const step = [];

                        changes.forEach(({ id, key, value }) => {
                            const row = this.cache[id];

                            if (! row || value === undefined || this.isLocked(row, this.column(key))) {
                                return;
                            }

                            const before = this.value(row, key);

                            if (this.same(this.column(key), before, value)) {
                                return;
                            }

                            this.setValue(id, key, value);

                            step.push({ id, key, before, after: value });
                        });

                        if (step.length) {
                            this.history.push(step);

                            if (this.history.length > 300) {
                                this.history.shift();
                            }

                            this.future = [];
                        }

                        return step.length;
                    },

                    undo() {
                        const step = this.history.pop();

                        if (! step) {
                            return;
                        }

                        step.forEach(change => this.setValue(change.id, change.key, change.before));

                        this.future.push(step);
                    },

                    redo() {
                        const step = this.future.pop();

                        if (! step) {
                            return;
                        }

                        step.forEach(change => this.setValue(change.id, change.key, change.after));

                        this.history.push(step);
                    },

                    discardAll() {
                        if (! confirm(this.t('discard-confirm', { count: this.dirtyCount }))) {
                            return;
                        }

                        this.edits = {};

                        this.errors = {};

                        this.history = [];

                        this.future = [];
                    },

                    /* ---------------------------------------------------------
                     | Loading and saving
                     * ------------------------------------------------------- */

                    load(page = 1) {
                        const requestId = ++this.requestId;

                        this.isLoading = true;

                        const params = { ...this.filters, page };

                        Object.keys(params).forEach(key => params[key] === '' && delete params[key]);

                        this.$axios.get("{{ route('admin.catalog.products.bulk_edit.rows') }}", { params })
                            .then(response => {
                                if (requestId !== this.requestId) {
                                    return;
                                }

                                this.rows = response.data.data.map(row => {
                                    this.cache[row.id] = row;

                                    return row;
                                });

                                this.meta = response.data.meta;

                                this.checked = [];

                                this.active = {
                                    r: Math.min(this.active.r, Math.max(this.rows.length - 1, 0)),
                                    c: this.active.c,
                                };

                                this.anchor = { ...this.active };
                            })
                            .catch(error => this.flash('error', error.response?.data?.message || error.message))
                            .finally(() => {
                                if (requestId === this.requestId) {
                                    this.isLoading = false;
                                }
                            });
                    },

                    goToPage(page) {
                        this.load(page);

                        this.$refs.grid.scrollTop = 0;
                    },

                    sortBy(key) {
                        const column = this.column(key);

                        if (this.filters.sort === column.sortKey) {
                            this.filters.order = this.filters.order === 'asc' ? 'desc' : 'asc';
                        } else {
                            this.filters.sort = column.sortKey;

                            this.filters.order = 'asc';
                        }

                        this.load(1);
                    },

                    save() {
                        if (this.editor) {
                            this.commitEdit(0, 0);
                        }

                        if (! this.dirtyCount) {
                            this.flash('info', this.lang['nothing-to-save']);

                            return;
                        }

                        const snapshot = JSON.parse(JSON.stringify(this.edits));

                        this.isSaving = true;

                        this.$axios.put("{{ route('admin.catalog.products.bulk_edit.save') }}", {
                            rows: snapshot,
                            channel: "{{ core()->getRequestedChannelCode() }}",
                            locale: "{{ core()->getRequestedLocaleCode() }}",
                        })
                            .then(response => {
                                const { saved, errors, rows, message } = response.data;

                                saved.forEach(id => {
                                    if (rows[id]) {
                                        Object.assign(this.cache[id], rows[id]);
                                    }

                                    Object.entries(snapshot[id] || {}).forEach(([key, value]) => {
                                        if (this.edits[id] && key in this.edits[id] && this.same(this.column(key), this.edits[id][key], value)) {
                                            delete this.edits[id][key];
                                        }
                                    });

                                    if (this.edits[id] && ! Object.keys(this.edits[id]).length) {
                                        delete this.edits[id];
                                    }

                                    delete this.errors[id];

                                    this.savedFlash[id] = true;

                                    setTimeout(() => delete this.savedFlash[id], 1600);
                                });

                                Object.entries(errors).forEach(([id, fieldErrors]) => {
                                    this.errors[id] = fieldErrors;
                                });

                                this.flash(Object.keys(errors).length ? 'warning' : 'success', message);
                            })
                            .catch(error => this.flash('error', error.response?.data?.message || error.message))
                            .finally(() => {
                                this.isSaving = false;
                            });
                    },

                    onBeforeUnload(event) {
                        if (this.dirtyCount) {
                            event.preventDefault();

                            event.returnValue = this.lang['leave-warning'];
                        }
                    },

                    /* ---------------------------------------------------------
                     | Selection and keyboard
                     * ------------------------------------------------------- */

                    focusGrid() {
                        this.$refs.grid?.focus({ preventScroll: true });
                    },

                    select(r, c, extend = false) {
                        r = Math.max(0, Math.min(r, this.rows.length - 1));

                        c = Math.max(0, Math.min(c, this.visibleColumns.length - 1));

                        this.active = { r, c };

                        if (! extend) {
                            this.anchor = { r, c };
                        }

                        this.$nextTick(() => {
                            this.$refs.grid?.querySelector(`[data-cell="${r}-${c}"]`)?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
                        });
                    },

                    onCellMouseDown(r, c, event) {
                        if (event.button !== 0) {
                            return;
                        }

                        if (this.editor && (this.editor.r !== r || this.editor.c !== c)) {
                            this.commitEdit(0, 0);
                        }

                        this.select(r, c, event.shiftKey);

                        this.isSelecting = true;

                        event.preventDefault();

                        this.focusGrid();
                    },

                    onCellMouseEnter(r, c) {
                        if (this.isSelecting) {
                            this.active = { r, c };
                        }
                    },

                    onToggleClick(r, c, event) {
                        event.preventDefault();

                        this.select(r, c);

                        this.focusGrid();

                        this.toggleBool(r, c);
                    },

                    toggleAll() {
                        this.checked = this.checked.length === this.rows.length ? [] : this.rows.map(row => row.id);
                    },

                    onKeydown(event) {
                        if (this.editor || this.popover || ! this.rows.length) {
                            return;
                        }

                        const mod = event.ctrlKey || event.metaKey;

                        const key = event.key;

                        const { r, c } = this.active;

                        if (mod) {
                            const lower = key.toLowerCase();

                            if (lower === 'z' && ! event.shiftKey) {
                                event.preventDefault();

                                this.undo();
                            } else if (lower === 'y' || (lower === 'z' && event.shiftKey)) {
                                event.preventDefault();

                                this.redo();
                            } else if (lower === 's') {
                                event.preventDefault();

                                this.save();
                            } else if (lower === 'c') {
                                event.preventDefault();

                                this.copyRange();
                            } else if (lower === 'd') {
                                event.preventDefault();

                                this.fillDown();
                            } else if (lower === 'a') {
                                event.preventDefault();

                                this.anchor = { r: 0, c: 0 };

                                this.active = { r: this.rows.length - 1, c: this.visibleColumns.length - 1 };
                            }

                            return;
                        }

                        const moves = {
                            ArrowUp: [-1, 0],
                            ArrowDown: [1, 0],
                            ArrowLeft: [0, -1],
                            ArrowRight: [0, 1],
                        };

                        if (moves[key]) {
                            event.preventDefault();

                            this.select(r + moves[key][0], c + moves[key][1], event.shiftKey);
                        } else if (key === 'Tab') {
                            event.preventDefault();

                            this.select(r, c + (event.shiftKey ? -1 : 1));
                        } else if (key === 'Enter' || key === 'F2') {
                            event.preventDefault();

                            this.beginEdit(r, c);
                        } else if (key === ' ') {
                            event.preventDefault();

                            this.visibleColumns[c].type === 'bool' ? this.toggleRange() : this.beginEdit(r, c);
                        } else if (key === 'Delete' || key === 'Backspace') {
                            event.preventDefault();

                            this.clearRange();
                        } else if (key === 'Escape') {
                            this.anchor = { ...this.active };
                        } else if (key.length === 1 && ! event.altKey) {
                            const column = this.visibleColumns[c];

                            if (['text', 'money', 'number', 'int', 'longtext'].includes(column.type)) {
                                event.preventDefault();

                                this.beginEdit(r, c, key);
                            } else if (column.type === 'bool' && this.parseBool(key) !== undefined) {
                                event.preventDefault();

                                this.applyChanges(this.rangeCells().map(cell => ({ id: cell.row.id, key: cell.column.key, value: this.parseBool(key) })));
                            }
                        }
                    },

                    rangeCells() {
                        const { r1, r2, c1, c2 } = this.range;

                        const cells = [];

                        for (let r = r1; r <= r2; r++) {
                            for (let c = c1; c <= c2; c++) {
                                cells.push({ row: this.rows[r], column: this.visibleColumns[c], r, c });
                            }
                        }

                        return cells.filter(cell => cell.row && cell.column);
                    },

                    toggleBool(r, c) {
                        const row = this.rows[r];

                        const column = this.visibleColumns[c];

                        if (! row || column.type !== 'bool') {
                            return;
                        }

                        this.applyChanges([{ id: row.id, key: column.key, value: Number(this.value(row, column.key)) ? 0 : 1 }]);
                    },

                    toggleRange() {
                        const cells = this.rangeCells().filter(cell => cell.column.type === 'bool');

                        if (! cells.length) {
                            return;
                        }

                        const target = Number(this.value(this.rows[this.active.r], this.visibleColumns[this.active.c].key)) ? 0 : 1;

                        this.applyChanges(cells.map(cell => ({ id: cell.row.id, key: cell.column.key, value: target })));
                    },

                    clearRange() {
                        const empty = { categories: [], bool: undefined, images: undefined };

                        this.applyChanges(this.rangeCells().map(cell => ({
                            id: cell.row.id,
                            key: cell.column.key,
                            value: cell.column.type in empty ? empty[cell.column.type] : '',
                        })));
                    },

                    fillDown() {
                        let { r1, r2, c1, c2 } = this.range;

                        if (r1 === r2) {
                            if (r1 === 0) {
                                return;
                            }

                            r1 -= 1;
                        }

                        const changes = [];

                        for (let c = c1; c <= c2; c++) {
                            const column = this.visibleColumns[c];

                            if (column.type === 'images') {
                                continue;
                            }

                            const source = this.value(this.rows[r1], column.key);

                            for (let r = r1 + 1; r <= r2; r++) {
                                changes.push({ id: this.rows[r].id, key: column.key, value: Array.isArray(source) ? [...source] : source });
                            }
                        }

                        this.applyChanges(changes);
                    },

                    /* ---------------------------------------------------------
                     | Clipboard
                     * ------------------------------------------------------- */

                    copyRange() {
                        const { r1, r2, c1, c2 } = this.range;

                        const lines = [];

                        for (let r = r1; r <= r2; r++) {
                            const cells = [];

                            for (let c = c1; c <= c2; c++) {
                                let text = String(this.toText(this.rows[r], this.visibleColumns[c]));

                                if (/[\t\n"]/.test(text)) {
                                    text = '"' + text.replace(/"/g, '""') + '"';
                                }

                                cells.push(text);
                            }

                            lines.push(cells.join('\t'));
                        }

                        const text = lines.join('\n');

                        const fallback = () => {
                            const area = document.createElement('textarea');

                            area.value = text;

                            document.body.appendChild(area);

                            area.select();

                            document.execCommand('copy');

                            area.remove();

                            this.focusGrid();
                        };

                        navigator.clipboard?.writeText ? navigator.clipboard.writeText(text).catch(fallback) : fallback();
                    },

                    parseTsv(text) {
                        text = text.replace(/\r\n?/g, '\n');

                        if (text.endsWith('\n')) {
                            text = text.slice(0, -1);
                        }

                        const rows = [[]];

                        let cell = '';

                        let quoted = false;

                        for (let i = 0; i < text.length; i++) {
                            const char = text[i];

                            if (quoted) {
                                if (char === '"' && text[i + 1] === '"') {
                                    cell += '"';

                                    i++;
                                } else if (char === '"') {
                                    quoted = false;
                                } else {
                                    cell += char;
                                }
                            } else if (char === '"' && cell === '') {
                                quoted = true;
                            } else if (char === '\t') {
                                rows[rows.length - 1].push(cell);

                                cell = '';
                            } else if (char === '\n') {
                                rows[rows.length - 1].push(cell);

                                rows.push([]);

                                cell = '';
                            } else {
                                cell += char;
                            }
                        }

                        rows[rows.length - 1].push(cell);

                        return rows;
                    },

                    onPaste(event) {
                        if (document.activeElement !== this.$refs.grid || this.editor || this.popover || ! this.rows.length) {
                            return;
                        }

                        const text = event.clipboardData?.getData('text/plain');

                        if (! text) {
                            return;
                        }

                        event.preventDefault();

                        const matrix = this.parseTsv(text);

                        const { r1, r2, c1, c2 } = this.range;

                        const unknown = [];

                        const changes = [];

                        let clipped = false;

                        const push = (r, c, raw) => {
                            const row = this.rows[r];

                            const column = this.visibleColumns[c];

                            if (! row || ! column) {
                                clipped = true;

                                return;
                            }

                            const value = this.fromText(column, raw, unknown);

                            if (value !== undefined) {
                                changes.push({ id: row.id, key: column.key, value });
                            }
                        };

                        if (matrix.length === 1 && matrix[0].length === 1) {
                            /* One value fills the whole selection. */
                            for (let r = r1; r <= r2; r++) {
                                for (let c = c1; c <= c2; c++) {
                                    push(r, c, matrix[0][0]);
                                }
                            }
                        } else {
                            matrix.forEach((line, i) => line.forEach((raw, j) => push(r1 + i, c1 + j, raw)));

                            this.anchor = { r: r1, c: c1 };

                            this.active = {
                                r: Math.min(r1 + matrix.length - 1, this.rows.length - 1),
                                c: Math.min(c1 + Math.max(...matrix.map(line => line.length)) - 1, this.visibleColumns.length - 1),
                            };
                        }

                        this.applyChanges(changes);

                        if (unknown.length) {
                            this.flash('warning', this.t('unknown-categories', { names: [...new Set(unknown)].join(', ') }));
                        }

                        if (clipped) {
                            this.flash('info', this.lang['paste-clipped']);
                        }
                    },

                    /* ---------------------------------------------------------
                     | Cell editing
                     * ------------------------------------------------------- */

                    beginEdit(r, c, initial = null) {
                        const row = this.rows[r];

                        const column = this.visibleColumns[c];

                        if (! row || ! column) {
                            return;
                        }

                        this.select(r, c);

                        if (column.type === 'images') {
                            this.openImages(row);

                            return;
                        }

                        if (this.isLocked(row, column)) {
                            return;
                        }

                        if (column.type === 'bool') {
                            this.toggleBool(r, c);

                            return;
                        }

                        if (column.type === 'categories') {
                            this.openCategories(r, c);

                            return;
                        }

                        const current = this.value(row, column.key) ?? '';

                        if (column.type === 'rich') {
                            this.openRich(row, column.key);

                            return;
                        }

                        let value = String(current);

                        let wrapParagraph = false;

                        if (column.type === 'longtext' && /<[a-z][\s\S]*>/i.test(value)) {
                            const single = value.trim().match(/^<p>([^<]*)<\/p>$/i);

                            if (! single) {
                                /* Real formatting: use the rich editor so it isn't lost. */
                                this.openRich(row, column.key);

                                return;
                            }

                            const div = document.createElement('div');

                            div.innerHTML = single[1];

                            value = div.textContent;

                            wrapParagraph = true;
                        }

                        const multiline = column.type === 'longtext';

                        let style = null;

                        if (multiline) {
                            const rect = this.$refs.grid.querySelector(`[data-cell="${r}-${c}"]`).getBoundingClientRect();

                            style = {
                                top: Math.min(rect.top, window.innerHeight - 170) + 'px',
                                left: Math.min(rect.left, window.innerWidth - 400) + 'px',
                            };
                        }

                        this.editor = {
                            r,
                            c,
                            id: row.id,
                            key: column.key,
                            value: initial !== null ? initial : value,
                            multiline,
                            wrapParagraph: wrapParagraph || (multiline && value === '' && column.key === 'short_description'),
                            style,
                        };

                        this.$nextTick(() => {
                            const input = Array.isArray(this.$refs.editorInput) ? this.$refs.editorInput[0] : this.$refs.editorInput;

                            if (! input) {
                                return;
                            }

                            input.focus();

                            initial !== null ? input.setSelectionRange(input.value.length, input.value.length) : input.select();
                        });
                    },

                    onEditorKeydown(event) {
                        event.stopPropagation();

                        if (event.key === 'Escape') {
                            event.preventDefault();

                            this.editor = null;

                            this.focusGrid();
                        } else if (event.key === 'Enter' && ! (this.editor.multiline && (event.shiftKey || event.altKey))) {
                            event.preventDefault();

                            this.commitEdit(event.shiftKey ? -1 : 1, 0);
                        } else if (event.key === 'Tab') {
                            event.preventDefault();

                            this.commitEdit(0, event.shiftKey ? -1 : 1);
                        }
                    },

                    commitEdit(dr, dc) {
                        const editor = this.editor;

                        if (! editor) {
                            return;
                        }

                        this.editor = null;

                        const column = this.column(editor.key);

                        let value = editor.value;

                        if (['money', 'number', 'int'].includes(column.type)) {
                            value = this.parseNumber(value);
                        } else if (editor.wrapParagraph) {
                            value = String(value).trim() === ''
                                ? ''
                                : String(value).split(/\n{2,}/).map(part => '<p>' + this.escapeHtml(part).replace(/\n/g, '<br>') + '</p>').join('');
                        }

                        this.applyChanges([{ id: editor.id, key: editor.key, value }]);

                        if (dr || dc) {
                            this.select(editor.r + dr, editor.c + dc);
                        }

                        this.$nextTick(() => this.focusGrid());
                    },

                    onGridScroll() {
                        if (this.editor?.multiline) {
                            this.commitEdit(0, 0);
                        }
                    },

                    /* ---------------------------------------------------------
                     | Column resizing
                     * ------------------------------------------------------- */

                    startResize(column, event) {
                        this.resizing = { column, x: event.clientX, width: column.width };
                    },

                    onResizeMove(event) {
                        if (! this.resizing) {
                            return;
                        }

                        if (! (event.buttons & 1)) {
                            this.resizing = null;

                            this.saveLayout();

                            return;
                        }

                        this.resizing.column.width = Math.max(60, this.resizing.width + event.clientX - this.resizing.x);
                    },

                    onDocumentMouseDown(event) {
                        if (this.showColumnsMenu && ! event.target.closest('.relative')) {
                            this.showColumnsMenu = false;
                        }

                        if (this.popover && this.$refs.popover && ! this.$refs.popover.contains(event.target)) {
                            this.closePopover(true);
                        }
                    },

                    /* ---------------------------------------------------------
                     | Category picker
                     * ------------------------------------------------------- */

                    openCategories(r, c) {
                        const row = this.rows[r];

                        const column = this.visibleColumns[c];

                        const rect = this.$refs.grid.querySelector(`[data-cell="${r}-${c}"]`).getBoundingClientRect();

                        this.popover = {
                            id: row.id,
                            key: column.key,
                            selected: [...(this.value(row, column.key) || [])],
                            search: '',
                            style: {
                                top: Math.max(8, Math.min(rect.bottom + 4, window.innerHeight - 400)) + 'px',
                                left: Math.max(8, Math.min(rect.left, window.innerWidth - 340)) + 'px',
                            },
                        };

                        this.$nextTick(() => this.$refs.popoverSearch?.focus());
                    },

                    closePopover(apply) {
                        const popover = this.popover;

                        this.popover = null;

                        if (apply && popover) {
                            this.applyChanges([{ id: popover.id, key: popover.key, value: popover.selected.map(Number) }]);
                        }

                        this.$nextTick(() => this.focusGrid());
                    },

                    /* ---------------------------------------------------------
                     | Rich text
                     * ------------------------------------------------------- */

                    openRich(row, key) {
                        this.richDrawer = { row, key, value: this.value(row, key) ?? '' };

                        this.$refs.richDrawer.open();

                        setTimeout(() => {
                            if (! window.tinymce) {
                                return;
                            }

                            tinymce.remove('#bulk-edit-rich-editor');

                            tinymce.init({
                                selector: '#bulk-edit-rich-editor',
                                height: 460,
                                menubar: false,
                                relative_urls: false,
                                remove_script_host: false,
                                plugins: 'lists link code table',
                                toolbar: 'blocks | bold italic underline strikethrough | bullist numlist | alignleft aligncenter alignright | link table | removeformat | code',
                                skin: document.documentElement.classList.contains('dark') ? 'oxide-dark' : 'oxide',
                                content_css: document.documentElement.classList.contains('dark') ? 'dark' : 'default',
                            });
                        }, 60);
                    },

                    applyRich() {
                        const editor = window.tinymce?.get('bulk-edit-rich-editor');

                        const value = editor ? editor.getContent() : this.richDrawer.value;

                        this.applyChanges([{ id: this.richDrawer.row.id, key: this.richDrawer.key, value }]);

                        this.$refs.richDrawer.close();
                    },

                    onRichDrawerClose() {
                        window.tinymce?.remove('#bulk-edit-rich-editor');

                        this.richDrawer.row = null;

                        this.$nextTick(() => this.focusGrid());
                    },

                    /* ---------------------------------------------------------
                     | Pictures drawer
                     * ------------------------------------------------------- */

                    openImages(row, files = [], videoFiles = []) {
                        const stamp = Date.now();

                        this.imageDrawer.row = row;

                        this.imageDrawer.uploaded = row.images
                            .map(image => ({ id: image.id, url: image.url }))
                            .concat(files.map((file, index) => ({ id: 'drop_' + stamp + '_' + index, url: '', file })));

                        this.imageDrawer.videos = (row.videos || [])
                            .map(video => ({ id: video.id, url: video.url }))
                            .concat(videoFiles.map((file, index) => ({ id: 'drop_v_' + stamp + '_' + index, url: '', file })));

                        this.imageDrawer.initial = row.images.map(image => 'e:' + image.id).join(',');

                        this.imageDrawer.initialVideos = (row.videos || []).map(video => 'e:' + video.id).join(',');

                        this.imageDrawer.key++;

                        this.$refs.imageDrawer.open();
                    },

                    /**
                     * Read one media section of the drawer form (`images[files]`
                     * or `videos[files]`) into order tokens and uploads.
                     */
                    collectMedia(prefix) {
                        const form = this.$refs.imageForm;

                        if (! form) {
                            return null;
                        }

                        const data = new FormData();

                        const tokens = [];

                        let index = 0;

                        form.querySelectorAll('input[name^="' + prefix + '"]').forEach(input => {
                            if (input.type === 'hidden') {
                                const match = input.name.match(/\[(\d+)\]$/);

                                if (match) {
                                    tokens.push('e:' + match[1]);
                                }
                            } else if (input.type === 'file' && input.files.length) {
                                data.append('files[' + index + ']', input.files[0]);

                                tokens.push('n:' + index);

                                index++;
                            }
                        });

                        tokens.forEach(token => data.append('order[]', token));

                        return { data, tokens };
                    },

                    collectImages() {
                        return this.collectMedia('images[files]');
                    },

                    collectVideos() {
                        return this.collectMedia('videos[files]');
                    },

                    videosDirty() {
                        const collected = this.collectVideos();

                        return !! collected && collected.tokens.join(',') !== this.imageDrawer.initialVideos;
                    },

                    imagesDirty() {
                        const collected = this.collectImages();

                        return (!! collected && collected.tokens.join(',') !== this.imageDrawer.initial) || this.videosDirty();
                    },

                    imageDrawerNeighbour(step) {
                        if (! this.imageDrawer.row) {
                            return null;
                        }

                        const index = this.rows.findIndex(row => row.id === this.imageDrawer.row.id);

                        return index === -1 ? null : this.rows[index + step] ?? null;
                    },

                    stepImages(step) {
                        const next = this.imageDrawerNeighbour(step);

                        if (! next || (this.imagesDirty() && ! confirm(this.lang.images['discard-confirm']))) {
                            return;
                        }

                        this.openImages(next);

                        this.select(this.rows.indexOf(next), this.active.c);
                    },

                    async saveImages() {
                        const row = this.imageDrawer.row;

                        const images = this.collectImages();

                        const videos = this.collectVideos();

                        if (! row || ! images || ! videos) {
                            return;
                        }

                        const saveImages = images.tokens.join(',') !== this.imageDrawer.initial;

                        const saveVideos = videos.tokens.join(',') !== this.imageDrawer.initialVideos;

                        this.imageDrawer.isSaving = true;

                        const messages = [];

                        try {
                            /* Nothing changed: still post pictures, as before, to confirm the save. */
                            if (saveImages || ! saveVideos) {
                                const response = await this.$axios.post("{{ route('admin.catalog.products.bulk_edit.images', '__ID__') }}".replace('__ID__', row.id), images.data);

                                this.cache[row.id].images = response.data.images;

                                messages.push(response.data.message);
                            }

                            if (saveVideos) {
                                const response = await this.$axios.post("{{ route('admin.catalog.products.bulk_edit.videos', '__ID__') }}".replace('__ID__', row.id), videos.data);

                                this.cache[row.id].videos = response.data.videos;

                                messages.push(response.data.message);
                            }

                            this.flash('success', messages.length > 1 ? this.lang.images['media-saved'] : messages[0]);

                            if (this.imageDrawer.row?.id === row.id) {
                                this.openImages(this.cache[row.id]);
                            }
                        } catch (error) {
                            const errors = error.response?.data?.errors;

                            this.flash('error', errors ? Object.values(errors).flat()[0] : (error.response?.data?.message || error.message));

                            /* Pictures may already be stored: show what the server has. */
                            if (messages.length && this.imageDrawer.row?.id === row.id) {
                                this.imageDrawer.initial = this.cache[row.id].images.map(image => 'e:' + image.id).join(',');
                            }
                        } finally {
                            this.imageDrawer.isSaving = false;
                        }
                    },

                    onImageDrawerClose() {
                        this.imageDrawer.row = null;

                        this.$nextTick(() => this.focusGrid());
                    },

                    /* ---------------------------------------------------------
                     | Drag & drop photos
                     * ------------------------------------------------------- */

                    hasFiles(event) {
                        return Array.from(event.dataTransfer?.types || []).includes('Files');
                    },

                    onDragEnter(event) {
                        if (! this.hasFiles(event)) {
                            return;
                        }

                        this.dragDepth++;

                        this.dragging = true;
                    },

                    onDragOver(event) {
                        if (! this.hasFiles(event)) {
                            return;
                        }

                        event.preventDefault();

                        const cell = event.target.closest?.('[data-image-cell]');

                        this.dropRowId = cell ? Number(cell.dataset.imageCell) : null;
                    },

                    onDragLeave(event) {
                        if (! this.hasFiles(event)) {
                            return;
                        }

                        this.dragDepth = Math.max(0, this.dragDepth - 1);

                        if (! this.dragDepth) {
                            this.dragging = false;

                            this.dropRowId = null;
                        }
                    },

                    onDrop(event) {
                        if (! this.hasFiles(event)) {
                            return;
                        }

                        event.preventDefault();

                        const rowId = this.dropRowId;

                        this.dragging = false;

                        this.dragDepth = 0;

                        this.dropRowId = null;

                        const files = Array.from(event.dataTransfer.files);

                        const images = files.filter(file => /^image\//.test(file.type) || /\.(jpe?g|png|webp|bmp)$/i.test(file.name));

                        const videos = files.filter(file => /^video\//.test(file.type) || /\.(mp4|webm|mov)$/i.test(file.name));

                        if (! images.length && ! videos.length) {
                            this.flash('warning', this.lang.images['not-images']);

                            return;
                        }

                        /* Drawer already open: add the files to it. */
                        if (this.imageDrawer.row && this.$refs.media) {
                            const stamp = Date.now();

                            images.forEach((file, index) => {
                                this.$refs.media.images.push({ id: 'drop_' + stamp + '_' + index, url: '', file });
                            });

                            videos.forEach((file, index) => {
                                this.$refs.videoMedia?.videos.push({ id: 'drop_v_' + stamp + '_' + index, url: '', file });
                            });

                            return;
                        }

                        if (rowId && this.cache[rowId]) {
                            this.openImages(this.cache[rowId], images, videos);

                            return;
                        }

                        /* Only photos are matched to products by file name. */
                        if (videos.length) {
                            this.flash('warning', this.lang.images['videos-need-row']);
                        }

                        if (images.length) {
                            this.startMatch(images);
                        }
                    },

                    startMatch(files) {
                        this.$axios.post("{{ route('admin.catalog.products.bulk_edit.match_images') }}", {
                            preview: 1,
                            names: files.map(file => file.name),
                        })
                            .then(response => {
                                if (! response.data.matched.length) {
                                    this.flash('warning', this.lang.images['no-match']);

                                    return;
                                }

                                Object.values(this.match.previews).forEach(url => URL.revokeObjectURL(url));

                                this.match = {
                                    files,
                                    previews: Object.fromEntries(response.data.matched.map(item => [item.index, URL.createObjectURL(files[item.index])])),
                                    matched: response.data.matched,
                                    unmatched: response.data.unmatched,
                                    mode: this.match.mode,
                                    isUploading: false,
                                };

                                this.$refs.matchDrawer.open();
                            })
                            .catch(error => this.flash('error', error.response?.data?.message || error.message));
                    },

                    confirmMatch() {
                        const data = new FormData();

                        data.append('mode', this.match.mode);

                        this.match.matched.forEach(item => data.append('files[' + item.index + ']', this.match.files[item.index]));

                        this.match.isUploading = true;

                        this.$axios.post("{{ route('admin.catalog.products.bulk_edit.match_images') }}", data)
                            .then(response => {
                                Object.entries(response.data.images).forEach(([id, images]) => {
                                    if (this.cache[id]) {
                                        this.cache[id].images = images;
                                    }
                                });

                                this.flash('success', response.data.message);

                                this.$refs.matchDrawer.close();
                            })
                            .catch(error => {
                                const errors = error.response?.data?.errors;

                                this.flash('error', errors ? Object.values(errors).flat()[0] : (error.response?.data?.message || error.message));
                            })
                            .finally(() => {
                                this.match.isUploading = false;
                            });
                    },

                    /* ---------------------------------------------------------
                     | Bulk actions on checked rows
                     * ------------------------------------------------------- */

                    checkedRows() {
                        return this.checked.map(id => this.cache[id]).filter(Boolean);
                    },

                    reportBulk(count) {
                        this.flash('success', this.t('bulk.applied', { count }));
                    },

                    bulkSetField() {
                        const column = this.column(this.bulk.field);

                        if (! column) {
                            return;
                        }

                        const value = this.fromText(column, column.type === 'bool' ? (this.bulk.value || '0') : this.bulk.value);

                        if (value === undefined) {
                            return;
                        }

                        this.reportBulk(this.applyChanges(this.checkedRows().map(row => ({ id: row.id, key: column.key, value }))));
                    },

                    bulkAdjustPrice() {
                        const amount = Number(this.parseNumber(this.bulk.priceValue));

                        if (! amount || isNaN(amount)) {
                            return;
                        }

                        const sign = this.bulk.priceMode === 'increase' ? 1 : -1;

                        const changes = this.checkedRows().map(row => {
                            const price = Number(this.value(row, 'price'));

                            if (this.value(row, 'price') === null || this.value(row, 'price') === '' || isNaN(price)) {
                                return null;
                            }

                            const next = this.bulk.priceUnit === 'percent'
                                ? price * (1 + sign * amount / 100)
                                : price + sign * amount;

                            return { id: row.id, key: 'price', value: String(Math.max(0, Math.round(next * 100) / 100)) };
                        }).filter(Boolean);

                        this.reportBulk(this.applyChanges(changes));
                    },

                    bulkCategory(add) {
                        const categoryId = Number(this.bulk.categoryId);

                        const changes = this.checkedRows().map(row => {
                            const current = (this.value(row, 'category_ids') || []).map(Number);

                            const next = add
                                ? [...new Set([...current, categoryId])]
                                : current.filter(id => id !== categoryId);

                            return { id: row.id, key: 'category_ids', value: next };
                        });

                        this.reportBulk(this.applyChanges(changes));
                    },

                    bulkStatus(status) {
                        this.reportBulk(this.applyChanges(this.checkedRows().map(row => ({ id: row.id, key: 'status', value: status }))));
                    },
                },
            });
        </script>
    @endPushOnce
</x-admin::layouts>
