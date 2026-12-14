<script setup>
/**
 * Presentational table. Columns: [{ key, label, align?, class? }]
 * Rows: array of objects. Custom cells via #cell-<key>="{ row, value }".
 * Filtering/sorting/pagination are server-driven by the page (see
 * docs/design/page-specifications.md admin pattern); this component only
 * renders what it is given, with an honest empty state.
 */
defineProps({
    columns: { type: Array, required: true },
    rows: { type: Array, default: () => [] },
    rowKey: { type: String, default: 'id' },
    emptyText: { type: String, required: true },
    caption: { type: String, default: undefined },
});
</script>

<template>
    <div class="overflow-x-auto rounded-card bg-white shadow-card ring-1 ring-navy-100">
        <table class="min-w-full divide-y divide-navy-100 text-sm">
            <caption v-if="caption" class="sr-only">{{ caption }}</caption>
            <thead class="bg-ivory-50">
                <tr>
                    <th
                        v-for="col in columns"
                        :key="col.key"
                        scope="col"
                        :class="[
                            'px-4 py-3 text-xs font-bold uppercase tracking-wider text-navy-500',
                            col.align === 'right' ? 'text-right' : col.align === 'center' ? 'text-center' : 'text-left',
                        ]"
                    >
                        {{ col.label }}
                    </th>
                </tr>
            </thead>
            <tbody class="divide-y divide-navy-50">
                <tr v-for="row in rows" :key="row[rowKey]" class="hover:bg-ivory-50">
                    <td
                        v-for="col in columns"
                        :key="col.key"
                        :class="[
                            'px-4 py-3 text-navy-800',
                            col.align === 'right' ? 'text-right' : col.align === 'center' ? 'text-center' : '',
                            col.class || '',
                        ]"
                    >
                        <slot :name="`cell-${col.key}`" :row="row" :value="row[col.key]">
                            {{ row[col.key] }}
                        </slot>
                    </td>
                </tr>
                <tr v-if="rows.length === 0">
                    <td :colspan="columns.length" class="px-4 py-10 text-center text-navy-500">
                        {{ emptyText }}
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
