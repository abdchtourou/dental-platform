<script setup lang="ts">
/**
 * Panel users (Figma frame 61; super admin only: the route and the sidebar item need `admins.manage`).
 * Name and email, role pill, the role's plain-language description (short text from the frame; the API's
 * longer Arabic description is in the tooltip), MFA, active state and last login. Rows: «تعديل»
 * and the MFA reset; the own row is read-only («أنت»).
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useQuery } from '@tanstack/vue-query'
import { KeyRound, Pencil } from 'lucide-vue-next'
import { adminKeys, listAdmins, type AdminRow } from '@/api/admins'
import { useSessionStore } from '@/stores/session'
import { formatRelative } from '@/lib/format'
import PageHeader from '@/components/ui/PageHeader.vue'
import DataTable, { type Column } from '@/components/ui/DataTable.vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppPill, { type PillTone } from '@/components/ui/AppPill.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import CreateAdminModal from './CreateAdminModal.vue'
import EditAdminModal from './EditAdminModal.vue'
import MfaResetModal from './MfaResetModal.vue'
import IconPlus from '@/assets/figma/plus.svg?component'

const { t } = useI18n()
const session = useSessionStore()
const page = ref(1)

const query = useQuery({
  queryKey: computed(() => adminKeys.list(page.value)),
  queryFn: () => listAdmins(page.value),
})

const columns = computed<Column[]>(() => [
  { key: 'name', label: t('admins.columns.name') },
  { key: 'role', label: t('admins.columns.role') },
  { key: 'permissions', label: t('admins.columns.permissions'), class: 'max-lg:hidden' },
  { key: 'mfa', label: t('admins.columns.mfa') },
  { key: 'status', label: t('admins.columns.status') },
  { key: 'lastLogin', label: t('admins.columns.lastLogin'), class: 'max-lg:hidden' },
  { key: 'actions', label: t('admins.columns.actions'), hideLabel: true, align: 'end' },
])
const roleTone: Record<string, PillTone> = { super_admin: 'brand', auditor: 'succ', support: 'neu' }
const isSelf = (a: AdminRow) => a.id === session.admin?.id

const createOpen = ref(false)
const editing = ref<AdminRow | null>(null)
const resetting = ref<AdminRow | null>(null)
const editOpen = computed({
  get: () => editing.value !== null,
  set: (v) => {
    if (!v) editing.value = null
  },
})
const resetOpen = computed({
  get: () => resetting.value !== null,
  set: (v) => {
    if (!v) resetting.value = null
  },
})
const rowKey = (a: AdminRow) => a.id
</script>

<template>
  <PageHeader :title="t('admins.title')" :description="t('admins.description')">
    <template #actions>
      <AppButton @click="createOpen = true">
        <template #icon><FigmaIcon :icon="IconPlus" class="size-4" /></template>
        {{ t('admins.invite') }}
      </AppButton>
    </template>
  </PageHeader>

  <DataTable
    :columns="columns"
    :rows="query.data.value?.data ?? []"
    :row-key="rowKey"
    :caption="t('admins.caption')"
    :loading="query.isPending.value"
    :error="query.error.value"
    :meta="query.data.value?.meta ?? null"
    :empty-text="t('admins.empty')"
    @page="page = $event"
    @retry="query.refetch()"
  >
    <template #cell-name="{ row }">
      <span class="flex flex-col gap-0.5">
        <span class="flex items-center gap-2">
          <span class="type-td-strong text-primary">{{ row.full_name }}</span>
          <AppPill v-if="isSelf(row)" tone="brand" :dot="false">{{ t('admins.you') }}</AppPill>
        </span>
        <bdi dir="ltr" class="type-meta text-muted">{{ row.email }}</bdi>
      </span>
    </template>
    <template #cell-role="{ row }">
      <AppPill :tone="roleTone[row.role] ?? 'neu'">
        <span :dir="row.role === 'super_admin' ? 'ltr' : undefined">{{
          t(`admins.roleNames.${row.role}`)
        }}</span>
      </AppPill>
    </template>
    <template #cell-permissions="{ row }">
      <span class="type-body text-secondary" :title="row.role_description ?? undefined">
        {{ t(`admins.roleDescriptions.${row.role}`) }}
      </span>
    </template>
    <template #cell-mfa="{ row }">
      <AppPill :tone="row.mfa_enabled ? 'succ' : 'neu'">{{
        row.mfa_enabled ? t('admins.mfaOn') : t('admins.mfaOff')
      }}</AppPill>
    </template>
    <template #cell-status="{ row }">
      <AppPill :tone="row.is_active ? 'succ' : 'err'" data-testid="admin-status">
        {{ row.is_active ? t('admins.active') : t('admins.inactive') }}
      </AppPill>
    </template>
    <template #cell-lastLogin="{ row }">
      {{ row.last_login_at ? formatRelative(row.last_login_at) : t('admins.never') }}
    </template>
    <template #cell-actions="{ row }">
      <span v-if="isSelf(row)" class="type-meta text-muted" :title="t('admins.ownRow')">—</span>
      <span v-else class="flex justify-end gap-1.5">
        <AppButton
          variant="secondary"
          size="sm"
          :aria-label="`${t('admins.edit')}: ${row.full_name}`"
          @click="editing = row"
        >
          <template #icon><Pencil :size="15" :stroke-width="1.8" aria-hidden="true" /></template>
          {{ t('admins.edit') }}
        </AppButton>
        <AppButton
          v-if="row.mfa_enabled"
          variant="secondary"
          size="sm"
          :aria-label="`${t('admins.mfa.open')}: ${row.full_name}`"
          :title="t('admins.mfa.open')"
          @click="resetting = row"
        >
          <KeyRound :size="15" :stroke-width="1.8" aria-hidden="true" />
        </AppButton>
      </span>
    </template>
  </DataTable>
  <p class="type-meta text-muted">{{ t('admins.ownRow') }}</p>

  <CreateAdminModal v-model:open="createOpen" />
  <EditAdminModal v-if="editing" v-model:open="editOpen" :admin="editing" />
  <MfaResetModal v-if="resetting" v-model:open="resetOpen" :admin="resetting" />
</template>
