<script setup lang="ts">
import { ElMessage, ElMessageBox } from 'element-plus'
import { onBeforeRouteLeave } from 'vue-router'
import type { ConfigGroup, GroupForm } from '~/base/api/systemConfig'
import { groupForm, groups, saveValues } from '~/base/api/systemConfig'
import hasAuth from '@/utils/permission/hasAuth'
import useSiteStore from '@/store/modules/useSiteStore'
import useUploadPolicyStore from '@/store/modules/useUploadPolicyStore'
import ConfigField from './ConfigField.vue'
import ConfigManager from './ConfigManager.vue'
import StoragePanel from './StoragePanel.vue'

defineOptions({ name: 'SystemConfig' })
const { globalTrans: t } = useTrans()
const uploadPolicy = useUploadPolicyStore()
const groupList = ref<ConfigGroup[]>([])
const active = ref('')
const form = ref<GroupForm>()
const values = ref<Record<string, unknown>>({})
const replacements = ref<Record<string, boolean>>({})
const initial = ref('')
const loading = ref(false)
const saving = ref(false)
const manager = ref(false)
const storagePanel = ref<InstanceType<typeof StoragePanel>>()
const site = useSiteStore()
const canWrite = computed(() => hasAuth(['system:config:update']))
const visibleItems = computed(() => form.value?.items.filter(item => !item.is_internal) ?? [])
const dirty = computed(() => JSON.stringify([values.value, replacements.value]) !== initial.value)
const suffixKeys = ['upload_allow_image', 'upload_allow_file']
function apply(data: GroupForm) {
  form.value = data
  values.value = {}
  replacements.value = {}
  for (const item of data.items) {
    if (item.is_internal) {
      continue
    }
    values.value[item.key] = item.is_sensitive
      ? ['json', 'array'].includes(item.input_type) ? item.input_type === 'json' ? '{}' : '[]' : item.input_type === 'switch' ? false : item.input_type === 'number' ? 0 : item.input_type === 'checkbox' ? [] : ''
      : suffixKeys.includes(item.key) && Array.isArray(item.value) ? item.value.join(',') : ['json', 'array'].includes(item.input_type) ? JSON.stringify(item.value, null, 2) : item.value
  }
  initial.value = JSON.stringify([values.value, replacements.value])
}
async function load() {
  loading.value = true
  try {
    groupList.value = (await groups()).data
    if (!groupList.value.some(group => group.code === active.value)) {
      active.value = groupList.value[0]?.code ?? ''
    }
    if (active.value) {
      apply((await groupForm(active.value)).data)
    }
  }
  finally {
    loading.value = false
  }
}
async function confirmLeave(): Promise<boolean> {
  if (!dirty.value && !storagePanel.value?.hasUnsaved()) {
    return true
  }
  try {
    await ElMessageBox.confirm(t('baseSystemConfig.unsaved'), t('baseSystemConfig.unsavedTitle'))
    return true
  }
  catch {
    return false
  }
}
async function choose(code: string | number) {
  if (saving.value || loading.value || !await confirmLeave()) {
    return
  }
  storagePanel.value?.discard()
  active.value = String(code)
  await load()
}
async function openManager() {
  if (!await confirmLeave()) {
    return
  }
  if (dirty.value) {
    await load()
  }
  storagePanel.value?.discard()
  manager.value = true
}
async function save() {
  if (!form.value || saving.value) {
    return
  }
  const submitted: Record<string, unknown> = {}
  try {
    for (const item of visibleItems.value) {
      if (item.is_sensitive && !replacements.value[item.key]) {
        continue
      }
      submitted[item.key] = suffixKeys.includes(item.key)
        ? [...new Set(String(values.value[item.key]).split(/[,，]/).map(value => value.trim().toLowerCase()).filter(Boolean))]
        : ['json', 'array'].includes(item.input_type) ? JSON.parse(String(values.value[item.key])) : values.value[item.key]
    }
  }
  catch {
    ElMessage.error(t('baseSystemConfig.jsonError'))
    return
  }
  saving.value = true
  try {
    apply((await saveValues(active.value, form.value.group.revision, submitted)).data)
    groupList.value = (await groups()).data
    ElMessage.success(t('baseSystemConfig.saved'))
    if (active.value === 'site_config') {
      await site.refresh(true)
    }
    if (active.value === 'upload_config' && hasAuth(['dataCenter:attachment:upload'])) {
      await uploadPolicy.refresh(true)
    }
  }
  finally {
    saving.value = false
  }
}
async function storageChanged() {
  if (dirty.value) {
    ElMessage.info(t('baseSystemConfig.storageChanged'))
  }
  if (!dirty.value) {
    await load()
  }
}
onMounted(load)
onBeforeRouteLeave(confirmLeave)
</script>

<template>
  <div v-loading="loading" class="p-4">
    <div class="mb-5 flex items-center justify-between">
      <div>
        <h2 class="text-xl font-semibold">
          {{ t('baseSystemConfig.title') }}
        </h2><p class="mt-1 text-sm text-gray-5">
          {{ t('baseSystemConfig.subtitle') }}
        </p>
      </div>
      <div class="flex gap-2">
        <el-button :disabled="loading || saving" @click="choose(active)">
          {{ t('baseSystemConfig.reload') }}
        </el-button>
        <el-button v-auth="['system:config:group:save', 'system:config:group:update', 'system:config:group:delete', 'system:config:item:save', 'system:config:item:update', 'system:config:item:delete']" :disabled="loading || saving" @click="openManager">
          {{ t('baseSystemConfig.manage') }}
        </el-button>
      </div>
    </div>
    <el-tabs :model-value="active" @tab-change="choose">
      <el-tab-pane v-for="group in groupList" :key="group.code" :label="group.name" :name="group.code" />
    </el-tabs>
    <el-card v-if="form" shadow="never">
      <el-alert v-if="active === 'upload_config'" :title="t('baseSystemConfig.uploadHelp')" type="info" :closable="false" class="mb-5" />
      <el-form label-width="180px" :disabled="!canWrite || saving" class="max-w-4xl">
        <el-form-item v-for="item in visibleItems" :key="item.id" :label="item.key === 'upload_allow_image' ? t('baseSystemConfig.imageTypes') : item.key === 'upload_allow_file' ? t('baseSystemConfig.fileTypes') : item.name">
          <div class="w-full">
            <template v-if="item.is_sensitive">
              <el-checkbox v-model="replacements[item.key]">
                {{ item.is_set ? t('baseSystemConfig.secretReplace') : t('baseSystemConfig.secretEnter') }}
              </el-checkbox>
              <ConfigField v-if="replacements[item.key]" v-model="values[item.key]" :item="item" :sensitive="true" :disabled="!canWrite || saving" />
            </template>
            <ConfigField v-else v-model="values[item.key]" :item="item" :suffix-list="suffixKeys.includes(item.key)" :disabled="!canWrite || saving" />
            <p v-if="item.remark" class="mt-1 text-xs text-gray-5">
              {{ item.remark }}
            </p>
          </div>
        </el-form-item>
        <el-empty v-if="!visibleItems.length" :description="t('baseSystemConfig.empty')" />
        <el-form-item v-if="visibleItems.length">
          <el-button v-auth="['system:config:update']" type="primary" :loading="saving" @click="save">
            {{ active === 'upload_config' ? t('baseSystemConfig.saveLimits') : t('baseSystemConfig.saveConfig') }}
          </el-button><span class="ml-3 text-gray-5">{{ t('baseSystemConfig.version') }} {{ form.group.revision }}</span>
        </el-form-item>
      </el-form>
    </el-card>
    <StoragePanel v-if="active === 'upload_config' && hasAuth(['system:storage:index'])" ref="storagePanel" @changed="storageChanged" />
    <el-drawer v-model="manager" :title="t('baseSystemConfig.managerTitle')" size="min(1000px, 95vw)" destroy-on-close :close-on-click-modal="false">
      <ConfigManager v-if="manager && form" :groups="groupList" :initial-group="form.group.id" @changed="load" />
    </el-drawer>
  </div>
</template>
