<script setup>
import { computed, reactive } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { Clock, MapPin, Video } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppBadge from '@/Components/ui/AppBadge.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import FormField from '@/Components/ui/FormField.vue';
import { formatMoney } from '@/composables/consultations';
import { inputClass } from '@/composables/forms';

const props = defineProps({
    service: { type: Object, required: true },
    policy: { type: Object, default: () => ({}) },
    lead_hours: { type: Number, default: 12 },
});
const { t, locale } = useI18n();
const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);

const selectedAddons = reactive({});
const form = useForm({
    service_slug: props.service.slug, package_id: null, mode: props.service.modes[0] || 'online',
    scheduled_at: '', timezone: 'Asia/Kathmandu', location_address: '', location_city: '', region: '',
    contact_phone: '', family_names: '', gotra: '', sankalp_purpose: '', sankalp_names: '', instructions: '',
    idempotency_key: `web-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`,
});
const total = computed(() => {
    const pkg = props.service.packages.find((p) => p.id === form.package_id);
    let sum = pkg ? pkg.price_paisa : props.service.base_price_paisa;
    for (const addon of props.service.addons) {
        if (selectedAddons[addon.id]) sum += addon.price_paisa;
    }
    return sum;
});
function submit() {
    form.transform((data) => ({
        service_slug: data.service_slug, package_id: data.package_id, mode: data.mode,
        scheduled_at: data.scheduled_at, timezone: data.timezone,
        location_address: data.location_address || null, location_city: data.location_city || null,
        region: data.region || null, contact_phone: data.contact_phone || null,
        family_details: { names: data.family_names.split(',').map((s) => s.trim()).filter(Boolean), gotra: data.gotra || null },
        sankalp_details: { purpose: data.sankalp_purpose || null, names: data.sankalp_names.split(',').map((s) => s.trim()).filter(Boolean) },
        instructions: data.instructions || null, idempotency_key: data.idempotency_key,
        addons: Object.keys(selectedAddons).filter((id) => selectedAddons[id]).map((id) => ({ id: Number(id), quantity: 1 })),
    })).post('/e-puja/bookings');
}
</script>

<template>
    <AppLayout>
        <Head :title="service.name" />
        <main class="mx-auto w-full max-w-6xl px-4 py-10 sm:px-6">
            <div class="grid gap-8 lg:grid-cols-5">
                <section class="lg:col-span-3">
                    <AppBadge v-if="service.category" tone="gold">{{ service.category.name }}</AppBadge>
                    <h1 class="mt-3 font-display text-3xl font-semibold text-navy-900">{{ service.name }}</h1>
                    <p v-if="service.description" class="mt-3 whitespace-pre-line text-navy-700">{{ service.description }}</p>
                    <ul class="mt-5 space-y-2 text-sm text-navy-700">
                        <li class="flex items-center gap-2"><Clock class="h-4 w-4 text-gold-600" aria-hidden="true" />{{ t('app.puja.minutes', { count: service.duration_minutes }) }}</li>
                        <li class="flex items-center gap-2"><Video class="h-4 w-4 text-gold-600" aria-hidden="true" />{{ service.modes.map((m) => t(`app.puja.${m}`)).join(' · ') }}</li>
                        <li v-if="service.regions?.length" class="flex items-center gap-2"><MapPin class="h-4 w-4 text-gold-600" aria-hidden="true" />{{ service.regions.join(', ') }}</li>
                    </ul>
                    <AppCard v-if="service.materials" class="mt-6">
                        <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.puja.materials') }}</h2>
                        <p class="mt-2 whitespace-pre-line text-sm text-navy-700">{{ service.materials }}</p>
                    </AppCard>
                    <AppCard v-if="service.location_requirements" class="mt-4">
                        <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.puja.location_requirements') }}</h2>
                        <p class="mt-2 whitespace-pre-line text-sm text-navy-700">{{ service.location_requirements }}</p>
                    </AppCard>
                    <AppCard class="mt-4">
                        <h2 class="font-display text-lg font-semibold text-navy-900">{{ t('app.puja.cancellation_policy') }}</h2>
                        <p class="mt-2 text-sm text-navy-700">{{ t('app.puja.policy_tiers', { full: policy.full_refund_hours, partial: policy.partial_refund_hours, percent: policy.partial_refund_percent }) }}</p>
                        <p v-if="service.cancellation_policy" class="mt-2 whitespace-pre-line text-sm text-navy-700">{{ service.cancellation_policy }}</p>
                    </AppCard>
                </section>

                <section class="lg:col-span-2">
                    <AppCard>
                        <h2 class="font-display text-xl font-semibold text-navy-900">{{ t('app.puja.booking_form_title') }}</h2>
                        <p class="mt-1 text-sm text-navy-600">{{ t('app.puja.lead_notice', { hours: lead_hours }) }}</p>
                        <form v-if="user" class="mt-5 space-y-4" @submit.prevent="submit">
                            <FormField :label="t('app.puja.package_label')" :error="form.errors.package_id">
                                <select v-model="form.package_id" :class="inputClass">
                                    <option :value="null">{{ t('app.puja.base_service') }} — {{ formatMoney(service.base_price_paisa, service.currency, locale) }}</option>
                                    <option v-for="pkg in service.packages" :key="pkg.id" :value="pkg.id">{{ pkg.name }} — {{ formatMoney(pkg.price_paisa, service.currency, locale) }}</option>
                                </select>
                            </FormField>
                            <fieldset v-if="service.addons.length">
                                <legend class="text-sm font-medium text-navy-800">{{ t('app.puja.addons') }}</legend>
                                <label v-for="addon in service.addons" :key="addon.id" class="mt-2 flex items-center justify-between gap-3 text-sm text-navy-700">
                                    <span class="flex items-center gap-2"><input v-model="selectedAddons[addon.id]" type="checkbox" class="h-4 w-4 rounded border-navy-300 text-royal-700" />{{ addon.name }}</span>
                                    <span>{{ formatMoney(addon.price_paisa, service.currency, locale) }}</span>
                                </label>
                            </fieldset>
                            <FormField :label="t('app.puja.mode_label')" :error="form.errors.mode">
                                <select v-model="form.mode" :class="inputClass">
                                    <option v-for="m in service.modes" :key="m" :value="m">{{ t(`app.puja.${m}`) }}</option>
                                </select>
                            </FormField>
                            <FormField :label="t('app.puja.scheduled_at')" :error="form.errors.scheduled_at || form.errors.puja">
                                <input v-model="form.scheduled_at" type="datetime-local" required :class="inputClass" />
                            </FormField>
                            <FormField :label="t('app.puja.timezone_label')" :error="form.errors.timezone">
                                <input v-model="form.timezone" :class="inputClass" />
                            </FormField>
                            <template v-if="form.mode === 'offline'">
                                <FormField :label="t('app.puja.location_address')"><input v-model="form.location_address" :class="inputClass" /></FormField>
                                <FormField :label="t('app.puja.location_city')"><input v-model="form.location_city" :class="inputClass" /></FormField>
                            </template>
                            <FormField :label="t('app.puja.region_label')"><input v-model="form.region" :class="inputClass" /></FormField>
                            <FormField :label="t('app.puja.contact_phone')"><input v-model="form.contact_phone" :class="inputClass" /></FormField>
                            <FormField :label="t('app.puja.family_names')"><input v-model="form.family_names" :class="inputClass" /></FormField>
                            <FormField :label="t('app.puja.gotra')"><input v-model="form.gotra" :class="inputClass" /></FormField>
                            <FormField :label="t('app.puja.sankalp_purpose')"><input v-model="form.sankalp_purpose" :class="inputClass" /></FormField>
                            <FormField :label="t('app.puja.sankalp_names')"><input v-model="form.sankalp_names" :class="inputClass" /></FormField>
                            <FormField :label="t('app.puja.instructions')"><textarea v-model="form.instructions" rows="3" :class="inputClass" /></FormField>
                            <div class="flex items-center justify-between border-t border-navy-100 pt-4">
                                <span class="text-sm text-navy-600">{{ t('app.puja.total') }}</span>
                                <span class="font-display text-xl font-semibold text-navy-900">{{ formatMoney(total, service.currency, locale) }}</span>
                            </div>
                            <button type="submit" :disabled="form.processing" class="min-h-11 w-full rounded-control bg-gold-500 px-5 font-semibold text-navy-950 hover:bg-gold-400 disabled:opacity-60">{{ t('app.puja.create_booking') }}</button>
                        </form>
                        <div v-else class="mt-5">
                            <Link href="/login" class="inline-flex min-h-11 w-full items-center justify-center rounded-control bg-gold-500 px-5 font-semibold text-navy-950 hover:bg-gold-400">{{ t('app.puja.login_to_book') }}</Link>
                        </div>
                    </AppCard>
                </section>
            </div>
        </main>
    </AppLayout>
</template>
