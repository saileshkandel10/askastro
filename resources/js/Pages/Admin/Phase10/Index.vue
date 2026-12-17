<script setup>
import { computed, reactive, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { BarChart3, FileText, Gift, LifeBuoy, Megaphone, Newspaper, TicketPercent, Crown, BellRing } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AppButton from '@/Components/ui/AppButton.vue';
import AppCard from '@/Components/ui/AppCard.vue';
import PageHeader from '@/Components/ui/PageHeader.vue';
import StatCard from '@/Components/ui/StatCard.vue';

const props = defineProps({
    section: String, pages: { type: Array, default: () => [] }, posts: { type: Array, default: () => [] },
    categories: { type: Array, default: () => [] }, can_publish: Boolean,
    banners: { type: Array, default: () => [] }, coupons: { type: Array, default: () => [] },
    scopes: { type: Array, default: () => [] }, referrals: { type: Array, default: () => [] },
    stats: { type: Object, default: () => ({}) }, plans: { type: Array, default: () => [] },
    members: { type: Array, default: () => [] }, tickets: { type: Array, default: () => [] },
    ticket: { type: Object, default: null }, agents: { type: Array, default: () => [] },
    analytics: { type: Object, default: null }, deliveries: { type: Array, default: () => [] },
    channel_status: { type: Object, default: () => ({}) }, filters: { type: Object, default: () => ({}) },
});
const { t } = useI18n();
const tabs = [
    ['pages', '/admin/cms/pages', FileText], ['blog', '/admin/blog', Newspaper], ['banners', '/admin/banners', Megaphone],
    ['coupons', '/admin/marketing/coupons', TicketPercent], ['referrals', '/admin/marketing/referrals', Gift],
    ['memberships', '/admin/marketing/memberships', Crown], ['support', '/admin/support', LifeBuoy],
    ['analytics', '/admin/analytics', BarChart3], ['deliveries', '/admin/notifications/deliveries', BellRing],
];
const npr = (p) => 'NPR ' + ((p || 0) / 100).toLocaleString();
const editing = ref(null);
const form = reactive({});
function startEdit(key, data) { editing.value = key; Object.keys(form).forEach(k => delete form[k]); Object.assign(form, JSON.parse(JSON.stringify(data))); }
function submit(method, url) { router[method](url, { ...form }, { onSuccess: () => { editing.value = null; } }); }
const reply = reactive({ message: '', is_internal: false });
const ticketUpdate = reactive({ status: props.ticket?.status, priority: props.ticket?.priority, assigned_to: props.ticket?.assigned_to });
const range = reactive({ from: props.analytics?.from, to: props.analytics?.to });
const inputCls = 'mt-1 w-full rounded-control border border-navy-200 px-3 py-2 text-sm';
const labelCls = 'block text-sm font-medium text-navy-700';
const locales = ['en', 'ne', 'hi'];
</script>
<template>
    <AdminLayout :active="section">
        <Head :title="t('app.phase10.admin.title')" />
        <PageHeader :title="t('app.phase10.admin.title')" />
        <nav class="mb-6 flex flex-wrap gap-2">
            <Link v-for="[key, href, icon] in tabs" :key="key" :href="href"
                class="inline-flex items-center gap-2 rounded-full px-4 py-2 text-sm font-medium"
                :class="section === key || (section === 'support_show' && key === 'support') ? 'bg-navy-900 text-white' : 'bg-white text-navy-700 border border-navy-200'">
                <component :is="icon" class="h-4 w-4" aria-hidden="true" />{{ t(`app.phase10.admin.${key}`) }}
            </Link>
        </nav>

        <!-- CMS Pages -->
        <section v-if="section === 'pages'" class="space-y-4">
            <AppButton @click="startEdit('new-page', { slug: '', page_type: 'custom', status: 'draft', title_en: '', body_en: '' })">{{ t('app.phase10.admin.new') }}</AppButton>
            <AppCard v-for="page in pages" :key="page.id">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="font-semibold">{{ page.title_en || page.title }} <span class="text-sm text-navy-500">/{{ page.slug }} · {{ page.status }}</span></p>
                        <p v-if="page.needs_legal_review" class="text-sm font-medium text-amber-700">{{ t('app.phase10.admin.draft_legal') }}</p>
                        <p class="text-xs text-navy-500">Versions: {{ page.versions?.length || 0 }}</p>
                    </div>
                    <div class="flex gap-2">
                        <AppButton variant="secondary" @click="startEdit('page-' + page.id, page)">{{ t('app.phase10.admin.edit') }}</AppButton>
                        <AppButton v-if="page.status !== 'published'" @click="router.post(`/admin/cms/pages/${page.id}/publish`, { legal_reviewed: false })">{{ t('app.phase10.admin.publish') }}</AppButton>
                        <AppButton v-if="page.needs_legal_review" @click="router.post(`/admin/cms/pages/${page.id}/publish`, { legal_reviewed: true })">{{ t('app.phase10.admin.legal_reviewed') }} + {{ t('app.phase10.admin.publish') }}</AppButton>
                        <AppButton v-else variant="secondary" @click="router.post(`/admin/cms/pages/${page.id}/unpublish`)">{{ t('app.phase10.admin.unpublish') }}</AppButton>
                    </div>
                </div>
                <form v-if="editing === 'page-' + page.id" class="mt-5 grid gap-4 md:grid-cols-2" @submit.prevent="submit('put', `/admin/cms/pages/${page.id}`)">
                    <label :class="labelCls">Slug<input v-model="form.slug" :disabled="page.is_system" :class="inputCls" /></label>
                    <label :class="labelCls">Status<select v-model="form.status" :class="inputCls"><option>draft</option><option>published</option><option>archived</option></select></label>
                    <template v-for="l in locales" :key="l">
                        <label :class="labelCls">Title ({{ l }})<input v-model="form[`title_${l}`]" :class="inputCls" /></label>
                        <label :class="labelCls">Meta title ({{ l }})<input v-model="form[`meta_title_${l}`]" :class="inputCls" /></label>
                        <label :class="labelCls">Body ({{ l }})<textarea v-model="form[`body_${l}`]" rows="6" :class="inputCls" /></label>
                        <label :class="labelCls">Meta description ({{ l }})<textarea v-model="form[`meta_description_${l}`]" rows="3" :class="inputCls" /></label>
                    </template>
                    <label :class="labelCls">Canonical URL<input v-model="form.canonical_url" :class="inputCls" /></label>
                    <label :class="labelCls">Robots<input v-model="form.robots" placeholder="index,follow" :class="inputCls" /></label>
                    <AppButton type="submit">{{ t('app.phase10.admin.save') }}</AppButton>
                </form>
            </AppCard>
            <AppCard v-if="editing === 'new-page'">
                <form class="grid gap-4 md:grid-cols-2" @submit.prevent="submit('post', '/admin/cms/pages')">
                    <label :class="labelCls">Slug<input v-model="form.slug" required :class="inputCls" /></label>
                    <label :class="labelCls">Title (en)<input v-model="form.title_en" :class="inputCls" /></label>
                    <label :class="labelCls">Body (en)<textarea v-model="form.body_en" rows="6" :class="inputCls" /></label>
                    <AppButton type="submit">{{ t('app.phase10.admin.save') }}</AppButton>
                </form>
            </AppCard>
        </section>

        <!-- Blog -->
        <section v-else-if="section === 'blog'" class="space-y-4">
            <AppButton @click="startEdit('new-post', { slug: '', title_en: '', excerpt_en: '', body_en: '', tags: [] })">{{ t('app.phase10.admin.new') }}</AppButton>
            <AppCard v-for="post in posts" :key="post.id">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="font-semibold">{{ post.title_en || post.title }} <span class="text-sm text-navy-500">/blog/{{ post.slug }} · {{ post.status }} · {{ post.author?.name }}</span></p>
                    <div class="flex flex-wrap gap-2">
                        <AppButton variant="secondary" @click="startEdit('post-' + post.id, { ...post, tags: post.tags.map(x => x.name) })">{{ t('app.phase10.admin.edit') }}</AppButton>
                        <AppButton v-if="post.status === 'draft'" variant="secondary" @click="router.post(`/admin/blog/${post.id}/transition`, { to: 'in_review' })">Submit review</AppButton>
                        <AppButton v-if="can_publish && post.status === 'in_review'" @click="router.post(`/admin/blog/${post.id}/transition`, { to: 'approved' })">Approve</AppButton>
                        <AppButton v-if="can_publish && post.status === 'approved'" @click="router.post(`/admin/blog/${post.id}/transition`, { to: 'published' })">{{ t('app.phase10.admin.publish') }}</AppButton>
                        <AppButton v-if="post.status !== 'archived'" variant="secondary" @click="router.post(`/admin/blog/${post.id}/transition`, { to: 'archived' })">Archive</AppButton>
                    </div>
                </div>
                <form v-if="editing === 'post-' + post.id" class="mt-5 grid gap-4 md:grid-cols-2" @submit.prevent="submit('put', `/admin/blog/${post.id}`)">
                    <label :class="labelCls">Slug<input v-model="form.slug" :class="inputCls" /></label>
                    <label :class="labelCls">Category<select v-model="form.category_id" :class="inputCls"><option :value="null">—</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name_en }}</option></select></label>
                    <template v-for="l in locales" :key="l">
                        <label :class="labelCls">Title ({{ l }})<input v-model="form[`title_${l}`]" :class="inputCls" /></label>
                        <label :class="labelCls">Excerpt ({{ l }})<textarea v-model="form[`excerpt_${l}`]" rows="2" :class="inputCls" /></label>
                        <label :class="labelCls">Body ({{ l }})<textarea v-model="form[`body_${l}`]" rows="8" :class="inputCls" /></label>
                        <label :class="labelCls">Meta description ({{ l }})<textarea v-model="form[`meta_description_${l}`]" rows="2" :class="inputCls" /></label>
                    </template>
                    <label :class="labelCls">Featured image URL<input v-model="form.featured_image" :class="inputCls" /></label>
                    <label :class="labelCls">Scheduled at<input v-model="form.scheduled_at" type="datetime-local" :class="inputCls" /></label>
                    <AppButton type="submit">{{ t('app.phase10.admin.save') }}</AppButton>
                </form>
            </AppCard>
            <AppCard v-if="editing === 'new-post'">
                <form class="grid gap-4 md:grid-cols-2" @submit.prevent="submit('post', '/admin/blog')">
                    <label :class="labelCls">Slug<input v-model="form.slug" required :class="inputCls" /></label>
                    <label :class="labelCls">Title (en)<input v-model="form.title_en" :class="inputCls" /></label>
                    <label :class="labelCls">Body (en)<textarea v-model="form.body_en" rows="8" :class="inputCls" /></label>
                    <AppButton type="submit">{{ t('app.phase10.admin.save') }}</AppButton>
                </form>
            </AppCard>
        </section>

        <!-- Banners -->
        <section v-else-if="section === 'banners'" class="space-y-4">
            <AppButton @click="startEdit('new-banner', { placement: 'announcement', is_visible: true, sort_order: 0, title_en: '', body_en: '', cta_label_en: '', cta_url: '/' })">{{ t('app.phase10.admin.new') }}</AppButton>
            <p v-if="!banners.length" class="text-navy-600">No banners — homepage shows its default content.</p>
            <AppCard v-for="banner in banners" :key="banner.id">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="font-semibold">{{ banner.placement }}<span v-if="banner.section_key"> · {{ banner.section_key }}</span>
                        <span class="text-sm text-navy-500">{{ banner.title }} · {{ banner.is_visible ? 'visible' : 'hidden' }} · #{{ banner.sort_order }}</span></p>
                    <div class="flex gap-2">
                        <AppButton variant="secondary" @click="startEdit('banner-' + banner.id, banner)">{{ t('app.phase10.admin.edit') }}</AppButton>
                        <AppButton variant="secondary" @click="router.delete(`/admin/banners/${banner.id}`)">{{ t('app.phase10.admin.delete') }}</AppButton>
                    </div>
                </div>
                <form v-if="editing === 'banner-' + banner.id" class="mt-5 grid gap-4 md:grid-cols-2" @submit.prevent="submit('put', `/admin/banners/${banner.id}`)">
                    <label :class="labelCls">Placement<select v-model="form.placement" :class="inputCls"><option>announcement</option><option>hero</option><option>section</option></select></label>
                    <label :class="labelCls">Section key<input v-model="form.section_key" :class="inputCls" /></label>
                    <template v-for="l in locales" :key="l">
                        <label :class="labelCls">Title ({{ l }})<input v-model="form[`title_${l}`]" :class="inputCls" /></label>
                        <label :class="labelCls">Body ({{ l }})<textarea v-model="form[`body_${l}`]" rows="2" :class="inputCls" /></label>
                        <label :class="labelCls">CTA label ({{ l }})<input v-model="form[`cta_label_${l}`]" :class="inputCls" /></label>
                    </template>
                    <label :class="labelCls">CTA URL<input v-model="form.cta_url" :class="inputCls" /></label>
                    <label :class="labelCls">Image URL<input v-model="form.image" :class="inputCls" /></label>
                    <label :class="labelCls">Sort order<input v-model.number="form.sort_order" type="number" :class="inputCls" /></label>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.is_visible" type="checkbox" class="h-5 w-5" /> Visible</label>
                    <AppButton type="submit">{{ t('app.phase10.admin.save') }}</AppButton>
                </form>
            </AppCard>
            <AppCard v-if="editing === 'new-banner'">
                <form class="grid gap-4 md:grid-cols-2" @submit.prevent="submit('post', '/admin/banners')">
                    <label :class="labelCls">Placement<select v-model="form.placement" :class="inputCls"><option>announcement</option><option>hero</option><option>section</option></select></label>
                    <label :class="labelCls">Title (en)<input v-model="form.title_en" :class="inputCls" /></label>
                    <label :class="labelCls">Body (en)<textarea v-model="form.body_en" rows="2" :class="inputCls" /></label>
                    <label :class="labelCls">CTA URL<input v-model="form.cta_url" :class="inputCls" /></label>
                    <AppButton type="submit">{{ t('app.phase10.admin.save') }}</AppButton>
                </form>
            </AppCard>
        </section>

        <!-- Coupons -->
        <section v-else-if="section === 'coupons'" class="space-y-4">
            <AppButton @click="startEdit('new-coupon', { code: '', type: 'percent', percent_bps: 1000, scopes: ['shop'], is_active: true, first_time_only: false })">{{ t('app.phase10.admin.new') }}</AppButton>
            <AppCard v-for="coupon in coupons" :key="coupon.id">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="font-semibold">{{ coupon.code }} <span class="text-sm text-navy-500">{{ coupon.type }} · {{ (coupon.scopes || []).join(', ') }} · used {{ coupon.used_count }} · discount {{ npr(coupon.discount_total_paisa) }}</span></p>
                    <AppButton variant="secondary" @click="startEdit('coupon-' + coupon.id, coupon)">{{ t('app.phase10.admin.edit') }}</AppButton>
                </div>
                <form v-if="editing === 'coupon-' + coupon.id" class="mt-5 grid gap-4 md:grid-cols-3" @submit.prevent="submit('put', `/admin/marketing/coupons/${coupon.id}`)">
                    <label :class="labelCls">Code<input v-model="form.code" :class="inputCls" /></label>
                    <label :class="labelCls">Type<select v-model="form.type" :class="inputCls"><option>fixed</option><option>percent</option></select></label>
                    <label :class="labelCls">Value paisa<input v-model.number="form.value_paisa" type="number" :class="inputCls" /></label>
                    <label :class="labelCls">Percent bps<input v-model.number="form.percent_bps" type="number" :class="inputCls" /></label>
                    <label :class="labelCls">Min spend paisa<input v-model.number="form.min_spend_paisa" type="number" :class="inputCls" /></label>
                    <label :class="labelCls">Max discount paisa<input v-model.number="form.max_discount_paisa" type="number" :class="inputCls" /></label>
                    <label :class="labelCls">Usage limit<input v-model.number="form.usage_limit" type="number" :class="inputCls" /></label>
                    <label :class="labelCls">Per-user limit<input v-model.number="form.per_user_limit" type="number" :class="inputCls" /></label>
                    <label :class="labelCls">Campaign<input v-model="form.campaign" :class="inputCls" /></label>
                    <label :class="labelCls">Country (ISO2)<input v-model="form.country_code" maxlength="2" :class="inputCls" /></label>
                    <label :class="labelCls">Currency<input v-model="form.currency" maxlength="3" :class="inputCls" /></label>
                    <label :class="labelCls">Expires at<input v-model="form.expires_at" type="datetime-local" :class="inputCls" /></label>
                    <div class="flex flex-wrap gap-3">
                        <label v-for="s in scopes" :key="s" class="flex items-center gap-1 text-sm"><input v-model="form.scopes" type="checkbox" :value="s" /> {{ s }}</label>
                    </div>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.first_time_only" type="checkbox" class="h-5 w-5" /> First-time only</label>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.is_active" type="checkbox" class="h-5 w-5" /> Active</label>
                    <AppButton type="submit">{{ t('app.phase10.admin.save') }}</AppButton>
                </form>
            </AppCard>
            <AppCard v-if="editing === 'new-coupon'">
                <form class="grid gap-4 md:grid-cols-3" @submit.prevent="submit('post', '/admin/marketing/coupons')">
                    <label :class="labelCls">Code<input v-model="form.code" required :class="inputCls" /></label>
                    <label :class="labelCls">Type<select v-model="form.type" :class="inputCls"><option>fixed</option><option>percent</option></select></label>
                    <label :class="labelCls">Percent bps<input v-model.number="form.percent_bps" type="number" :class="inputCls" /></label>
                    <label :class="labelCls">Value paisa<input v-model.number="form.value_paisa" type="number" :class="inputCls" /></label>
                    <div class="flex flex-wrap gap-3"><label v-for="s in scopes" :key="s" class="flex items-center gap-1 text-sm"><input v-model="form.scopes" type="checkbox" :value="s" /> {{ s }}</label></div>
                    <AppButton type="submit">{{ t('app.phase10.admin.save') }}</AppButton>
                </form>
            </AppCard>
        </section>

        <!-- Referrals -->
        <section v-else-if="section === 'referrals'" class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-4">
                <StatCard label="Total" :value="stats.total || 0" />
                <StatCard label="Rewarded" :value="stats.rewarded || 0" />
                <StatCard label="Flagged" :value="stats.flagged || 0" />
                <StatCard label="Rewards" :value="npr(stats.reward_paisa)" />
            </div>
            <AppCard v-for="r in referrals" :key="r.id" class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm"><strong>{{ r.referrer_name }}</strong> → {{ r.referee_name }} · {{ r.code }} · {{ r.status }}
                    <span v-if="r.flags?.length" class="text-amber-700">({{ r.flags.join(', ') }})</span> · {{ npr(r.referrer_reward_paisa + r.referee_reward_paisa) }}</p>
                <div class="flex gap-2">
                    <AppButton v-if="['pending','flagged'].includes(r.status)" @click="router.post(`/admin/marketing/referrals/${r.id}/approve`)">{{ t('app.phase10.admin.approve') }}</AppButton>
                    <AppButton v-if="r.status !== 'void'" variant="secondary" @click="router.post(`/admin/marketing/referrals/${r.id}/void`, { reason: 'admin void' })">{{ t('app.phase10.admin.void') }}</AppButton>
                </div>
            </AppCard>
        </section>

        <!-- Memberships -->
        <section v-else-if="section === 'memberships'" class="space-y-4">
            <AppButton @click="startEdit('new-plan', { slug: '', tier: 'premium', name_en: '', price_paisa: 0, duration_days: 30, is_active: true, benefits: {} })">{{ t('app.phase10.admin.new') }}</AppButton>
            <AppCard v-for="plan in plans" :key="plan.id">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="font-semibold">{{ plan.name }} <span class="text-sm text-navy-500">{{ plan.tier }} · {{ npr(plan.price_paisa) }} / {{ plan.duration_days }}d · {{ plan.is_active ? 'active' : 'inactive' }}</span></p>
                    <AppButton variant="secondary" @click="startEdit('plan-' + plan.id, plan)">{{ t('app.phase10.admin.edit') }}</AppButton>
                </div>
                <form v-if="editing === 'plan-' + plan.id" class="mt-5 grid gap-4 md:grid-cols-3" @submit.prevent="submit('put', `/admin/marketing/membership-plans/${plan.id}`)">
                    <label :class="labelCls">Slug<input v-model="form.slug" :class="inputCls" /></label>
                    <label :class="labelCls">Tier<select v-model="form.tier" :class="inputCls"><option>free</option><option>premium</option><option>vip</option></select></label>
                    <label :class="labelCls">Price paisa<input v-model.number="form.price_paisa" type="number" :class="inputCls" /></label>
                    <label :class="labelCls">Duration days<input v-model.number="form.duration_days" type="number" :class="inputCls" /></label>
                    <template v-for="l in locales" :key="l"><label :class="labelCls">Name ({{ l }})<input v-model="form[`name_${l}`]" :class="inputCls" /></label></template>
                    <label :class="labelCls">AI daily allowance<input v-model.number="form.benefits.ai_daily_allowance" type="number" :class="inputCls" /></label>
                    <label :class="labelCls">Course discount %<input v-model.number="form.benefits.course_discount_percent" type="number" :class="inputCls" /></label>
                    <label :class="labelCls">Shop discount %<input v-model.number="form.benefits.shop_discount_percent" type="number" :class="inputCls" /></label>
                    <label :class="labelCls">Consultation discount %<input v-model.number="form.benefits.consultation_discount_percent" type="number" :class="inputCls" /></label>
                    <label :class="labelCls">Free reports / month<input v-model.number="form.benefits.free_reports_per_month" type="number" :class="inputCls" /></label>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.is_active" type="checkbox" class="h-5 w-5" /> Active</label>
                    <AppButton type="submit">{{ t('app.phase10.admin.save') }}</AppButton>
                </form>
            </AppCard>
            <AppCard v-if="editing === 'new-plan'">
                <form class="grid gap-4 md:grid-cols-3" @submit.prevent="submit('post', '/admin/marketing/membership-plans')">
                    <label :class="labelCls">Slug<input v-model="form.slug" required :class="inputCls" /></label>
                    <label :class="labelCls">Name (en)<input v-model="form.name_en" :class="inputCls" /></label>
                    <label :class="labelCls">Price paisa<input v-model.number="form.price_paisa" type="number" :class="inputCls" /></label>
                    <AppButton type="submit">{{ t('app.phase10.admin.save') }}</AppButton>
                </form>
            </AppCard>
            <h2 class="pt-4 font-display text-xl font-semibold">Members</h2>
            <AppCard v-for="m in members" :key="m.id" class="flex justify-between text-sm">
                <span>{{ m.user_name }} · {{ m.plan?.name }}</span><span>{{ m.status }} · {{ m.ends_at?.slice(0,10) }} · {{ npr(m.price_snapshot_paisa) }}</span>
            </AppCard>
        </section>

        <!-- Support list -->
        <section v-else-if="section === 'support'" class="space-y-3">
            <AppCard v-for="ticket in tickets" :key="ticket.id">
                <Link :href="`/admin/support/${ticket.uuid}`" class="font-semibold">{{ ticket.subject }}</Link>
                <p class="mt-1 text-sm text-navy-500">{{ ticket.reference }} · {{ ticket.status }} · {{ ticket.priority }} ·
                    {{ ticket.user_name || ticket.guest_name || ticket.guest_email }}<span v-if="ticket.sla_breached" class="font-semibold text-red-700"> · SLA breached</span></p>
            </AppCard>
            <p v-if="!tickets.length" class="text-navy-600">{{ t('app.phase10.support.empty') }}</p>
        </section>

        <!-- Support detail -->
        <section v-else-if="section === 'support_show' && ticket" class="space-y-4">
            <h2 class="font-display text-2xl font-semibold">{{ ticket.subject }}</h2>
            <p class="text-sm text-navy-500">{{ ticket.reference }} · {{ ticket.user_name || ticket.guest_name }} ({{ ticket.user_email || ticket.guest_email }})</p>
            <AppCard class="grid gap-4 md:grid-cols-4">
                <label :class="labelCls">Status<select v-model="ticketUpdate.status" :class="inputCls"><option>open</option><option>pending</option><option>in_progress</option><option>resolved</option><option>closed</option></select></label>
                <label :class="labelCls">Priority<select v-model="ticketUpdate.priority" :class="inputCls"><option>low</option><option>normal</option><option>high</option><option>urgent</option></select></label>
                <label :class="labelCls">{{ t('app.phase10.support.assign') }}<select v-model="ticketUpdate.assigned_to" :class="inputCls"><option :value="null">—</option><option v-for="a in agents" :key="a.id" :value="a.id">{{ a.name }}</option></select></label>
                <AppButton class="self-end" @click="router.put(`/admin/support/${ticket.uuid}`, ticketUpdate)">{{ t('app.phase10.admin.save') }}</AppButton>
            </AppCard>
            <AppCard v-for="m in ticket.messages" :key="m.id" :class="m.is_internal ? 'border-amber-300 bg-amber-50' : ''">
                <p class="text-xs font-semibold text-navy-500">{{ m.author_name }} · {{ m.created_at?.slice(0,16).replace('T',' ') }}
                    <span v-if="m.is_internal" class="text-amber-700">· {{ t('app.phase10.support.internal_note') }}</span></p>
                <p class="mt-2 whitespace-pre-line">{{ m.body }}</p>
            </AppCard>
            <form class="space-y-3" @submit.prevent="router.post(`/admin/support/${ticket.uuid}/reply`, reply, { onSuccess: () => { reply.message = ''; } })">
                <textarea v-model="reply.message" required rows="4" :class="inputCls" />
                <label class="flex items-center gap-2 text-sm"><input v-model="reply.is_internal" type="checkbox" class="h-5 w-5" /> {{ t('app.phase10.support.internal_note') }}</label>
                <AppButton type="submit">{{ t('app.phase10.support.reply') }}</AppButton>
            </form>
        </section>

        <!-- Analytics -->
        <section v-else-if="section === 'analytics' && analytics" class="space-y-6">
            <form class="flex flex-wrap items-end gap-3" @submit.prevent="router.get('/admin/analytics', range)">
                <label :class="labelCls">{{ t('app.phase10.admin.date_from') }}<input v-model="range.from" type="date" :class="inputCls" /></label>
                <label :class="labelCls">{{ t('app.phase10.admin.date_to') }}<input v-model="range.to" type="date" :class="inputCls" /></label>
                <AppButton type="submit">{{ t('app.phase10.admin.apply') }}</AppButton>
            </form>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <StatCard :label="t('app.phase10.admin.registrations')" :value="analytics.registrations" />
                <StatCard :label="t('app.phase10.admin.activation')" :value="analytics.activation_percent + '%'" />
                <StatCard :label="t('app.phase10.admin.conversion')" :value="analytics.conversion_percent + '%'" />
                <StatCard :label="t('app.phase10.admin.churn')" :value="analytics.membership.churn_percent + '%'" />
            </div>
            <AppCard>
                <h3 class="font-semibold">{{ t('app.phase10.admin.revenue') }}: {{ npr(analytics.revenue_total_paisa) }}</h3>
                <ul class="mt-3 space-y-1 text-sm">
                    <li v-for="(v, k) in analytics.revenue_by_module_paisa" :key="k" class="flex justify-between"><span class="capitalize">{{ k }}</span><span>{{ npr(v) }}</span></li>
                </ul>
                <h3 class="mt-5 font-semibold">{{ t('app.phase10.admin.refunds') }}: {{ npr(analytics.refunds_total_paisa) }}</h3>
                <ul class="mt-2 space-y-1 text-sm">
                    <li v-for="(v, k) in analytics.refunds_paisa" :key="k" class="flex justify-between"><span class="capitalize">{{ k }}</span><span>{{ npr(v) }}</span></li>
                </ul>
            </AppCard>
            <AppCard>
                <h3 class="font-semibold">{{ t('app.phase10.admin.retention') }}</h3>
                <ul class="mt-2 space-y-1 text-sm">
                    <li v-for="c in analytics.retention_cohorts" :key="c.month" class="flex justify-between"><span>{{ c.month }} ({{ c.users }})</span><span>{{ c.retention_percent }}%</span></li>
                </ul>
                <h3 class="mt-5 font-semibold">{{ t('app.phase10.admin.campaigns') }} / Coupons / Referrals</h3>
                <ul class="mt-2 space-y-1 text-sm">
                    <li v-for="c in analytics.coupons" :key="c.code + c.scope" class="flex justify-between"><span>{{ c.code }} ({{ c.scope }}) ×{{ c.redemptions }}</span><span>-{{ npr(c.discount_paisa) }}</span></li>
                    <li class="flex justify-between"><span>Referrals rewarded</span><span>{{ analytics.referrals.rewarded }} · {{ npr(analytics.referrals.reward_paisa) }}</span></li>
                </ul>
            </AppCard>
        </section>

        <!-- Deliveries -->
        <section v-else-if="section === 'deliveries'" class="space-y-3">
            <p class="text-sm text-navy-600">
                <span v-for="(ok, ch) in channel_status" :key="ch" class="mr-4">{{ ch }}: <strong :class="ok ? 'text-green-700' : 'text-amber-700'">{{ ok ? 'configured' : t('app.phase10.notifications.not_configured') }}</strong></span>
            </p>
            <AppCard v-for="d in deliveries" :key="d.id" class="flex flex-wrap items-center justify-between gap-3 text-sm">
                <span>#{{ d.id }} {{ d.channel }} · {{ d.template_key }} · {{ d.recipient }} · <strong>{{ d.status }}</strong>
                    <span v-if="d.error" class="text-red-700">· {{ d.error }}</span></span>
                <AppButton variant="secondary" @click="router.post(`/admin/notifications/deliveries/${d.id}/retry`)">{{ t('app.phase10.admin.retry') }}</AppButton>
            </AppCard>
        </section>
    </AdminLayout>
</template>
