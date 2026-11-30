<script setup lang="ts">
/** Dev-only gallery of the shared components with Figma mock content (route /_ui, not in production). */
import { ref } from 'vue'
import PageHeader from '@/components/ui/PageHeader.vue'
import StatCard from '@/components/ui/StatCard.vue'
import FilterChips from '@/components/ui/FilterChips.vue'
import DataTable from '@/components/ui/DataTable.vue'
import AppPill, { type PillTone } from '@/components/ui/AppPill.vue'
import AppButton from '@/components/ui/AppButton.vue'
import AppTabs from '@/components/ui/AppTabs.vue'
import AppModal from '@/components/ui/AppModal.vue'
import AppDrawer from '@/components/ui/AppDrawer.vue'
import AppWizard from '@/components/ui/AppWizard.vue'
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue'
import FormField from '@/components/ui/FormField.vue'
import TextInput from '@/components/ui/TextInput.vue'
import SelectInput from '@/components/ui/SelectInput.vue'
import MoneyInput from '@/components/ui/MoneyInput.vue'
import SerialInput from '@/components/ui/SerialInput.vue'
import CheckboxCard from '@/components/ui/CheckboxCard.vue'
import RadioCards from '@/components/ui/RadioCards.vue'
import NoteBox from '@/components/ui/NoteBox.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import LoadingState from '@/components/ui/LoadingState.vue'
import JourneyStepper from '@/components/domain/JourneyStepper.vue'
import BatchSteps from '@/components/domain/BatchSteps.vue'
import CardPreview from '@/components/domain/CardPreview.vue'
import FigmaIcon from '@/components/ui/FigmaIcon.vue'
import IconPlus from '@/assets/figma/plus.svg?component'
import IconActivity from '@/assets/figma/stat-activity.svg?component'
import IconOwed from '@/assets/figma/stat-owed.svg?component'
import IconStudents from '@/assets/figma/stat-students.svg?component'
import IconRate from '@/assets/figma/stat-rate.svg?component'
import { useToastStore } from '@/stores/toast'
import { formatNumber } from '@/lib/format'
import { batchRows, journeySteps, text } from './galleryFixtures'

const toast = useToastStore()
const chip = ref('all')
const tab = ref('courses')
const modalOpen = ref(false)
const drawerOpen = ref(false)
const wizardOpen = ref(false)
const wizardStep = ref(0)
const confirmOpen = ref(false)
const name = ref('جامعة حماة')
const prefix = ref('H1')
const amount = ref<number | null>(null)
const serial = ref('ZZZ-1')
const accept = ref(true)
const deal = ref<string | undefined>('consignment')
const format = ref<string | undefined>('csv')
const icons = [IconActivity, IconOwed, IconStudents, IconRate]

const stageTone: Record<string, PillTone> = {
  generated: 'neu',
  printed: 'warn',
  delivered: 'brand',
  disabled: 'err',
}
const columns = Object.entries(text.columns).map(([key, label]) => ({ key, label }))
</script>

<template>
  <PageHeader :title="text.pageTitle" :description="text.pageDescription">
    <template #actions>
      <AppButton @click="wizardOpen = true">
        <template #icon><FigmaIcon :icon="IconPlus" class="size-4" /></template>
        {{ text.newBatch }}
      </AppButton>
    </template>
  </PageHeader>

  <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2 lg:grid-cols-4">
    <StatCard
      v-for="(s, i) in text.stats"
      :key="s.label"
      :label="s.label"
      :value="s.value"
      :unit="s.unit"
      :icon="icons[i]"
    />
  </div>

  <FilterChips v-model="chip" :options="text.chips" :label="text.columns.stage" />

  <DataTable
    :columns="columns"
    :rows="batchRows"
    :row-key="(r) => r.code"
    :caption="text.pageTitle"
    clickable
    @row-click="drawerOpen = true"
  >
    <template #cell-code="{ row }"
      ><span class="type-mono-id text-primary" dir="ltr">{{ row.code }}</span></template
    >
    <template #cell-quantity="{ row }">{{ formatNumber(row.quantity) }}</template>
    <template #cell-activated="{ row }">{{
      row.activated === null ? '—' : formatNumber(row.activated)
    }}</template>
    <template #cell-stage="{ row }"
      ><AppPill :tone="stageTone[row.stage]">{{ text.stages[row.stage] }}</AppPill></template
    >
    <template #cell-next="{ row }">
      <AppButton v-if="row.stage === 'generated'" variant="soft" size="sm">{{
        text.exportForPrint
      }}</AppButton>
      <AppButton v-else-if="row.stage === 'printed'" size="sm">{{ text.deliver }}</AppButton>
      <AppButton v-else variant="secondary" size="sm">{{ text.details }}</AppButton>
    </template>
  </DataTable>

  <section class="rounded-xl border border-soft bg-surface p-5 shadow-card">
    <JourneyStepper :title="text.journeyTitle" :steps="journeySteps" :next="text.next" />
  </section>

  <AppTabs v-model="tab" :tabs="text.tabs">
    <template #courses><EmptyState :message="text.empty" /></template>
    <template #tiers><LoadingState /></template>
  </AppTabs>

  <section
    class="grid gap-4 rounded-xl border border-soft bg-surface p-5 shadow-card md:grid-cols-2"
  >
    <FormField v-slot="{ id }" :label="text.universityName"
      ><TextInput :id="id" v-model="name"
    /></FormField>
    <FormField v-slot="{ id, invalid, describedBy }" :label="text.prefix" :error="text.prefixError">
      <TextInput
        :id="id"
        v-model="prefix"
        mono
        ltr
        :invalid="invalid"
        :aria-describedby="describedBy"
      />
    </FormField>
    <FormField v-slot="{ id }" :label="text.amount"
      ><MoneyInput :id="id" v-model="amount"
    /></FormField>
    <FormField v-slot="{ id }" :label="text.serial"
      ><SerialInput :id="id" v-model="serial"
    /></FormField>
    <FormField v-slot="{ id }" :label="text.columns.university">
      <SelectInput
        :id="id"
        v-model="format"
        :options="[
          { value: 'csv', label: 'CSV' },
          { value: 'pdf', label: 'PDF' },
        ]"
      />
    </FormField>
    <CheckboxCard
      v-model="accept"
      :title="text.acceptActivation"
      :description="text.acceptActivationHint"
    />
    <RadioCards v-model="deal" :options="text.deals" :label="text.dealType" />
    <div class="flex flex-col gap-3">
      <NoteBox tone="warn">{{ text.exportWarning }}</NoteBox>
      <NoteBox tone="err">{{ text.prefixError }}</NoteBox>
      <NoteBox tone="info">{{ text.next.description }}</NoteBox>
      <NoteBox tone="ok">{{ text.next.description }}</NoteBox>
    </div>
  </section>

  <section
    class="flex flex-wrap items-center gap-6 rounded-xl border border-soft bg-surface p-5 shadow-card"
  >
    <BatchSteps :current="1" />
    <BatchSteps :current="3" />
    <CardPreview serial="DMS-002400" />
    <AppButton variant="secondary" @click="modalOpen = true">{{ text.modalTitle }}</AppButton>
    <AppButton variant="danger" @click="confirmOpen = true">{{ text.disableAction }}</AppButton>
    <AppButton variant="soft" @click="toast.success(text.next.description)">{{
      text.next.title
    }}</AppButton>
  </section>

  <AppModal v-model:open="modalOpen" :title="text.modalTitle">
    <FormField v-slot="{ id, describedBy }" :label="text.universityName" :hint="text.prefixHint">
      <TextInput :id="id" v-model="name" :aria-describedby="describedBy" />
    </FormField>
    <template #footer>
      <AppButton variant="secondary" @click="modalOpen = false">{{
        $t('common.cancel')
      }}</AppButton>
      <AppButton>{{ text.addAndContinue }}</AppButton>
    </template>
  </AppModal>

  <AppDrawer v-model:open="drawerOpen" :title="text.drawerTitle">
    <BatchSteps :current="1" />
    <NoteBox tone="warn">{{ text.exportWarning }}</NoteBox>
  </AppDrawer>

  <AppWizard
    v-model:open="wizardOpen"
    v-model:step="wizardStep"
    :title="text.wizardTitle"
    :steps="text.wizardSteps"
    :finish-label="text.generate"
    @finish="wizardOpen = false"
  >
    <FormField v-slot="{ id }" :label="text.columns.quantity"
      ><MoneyInput :id="id" v-model="amount"
    /></FormField>
  </AppWizard>

  <ConfirmDialog
    v-model:open="confirmOpen"
    :title="text.disableAction"
    :confirm-label="text.disableAction"
    :reason-label="text.reason"
    @confirm="confirmOpen = false"
  >
    {{ text.exportWarning }}
  </ConfirmDialog>
</template>
