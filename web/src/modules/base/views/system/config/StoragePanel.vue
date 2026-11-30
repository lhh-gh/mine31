<script setup lang="ts">
import { ElMessage, ElMessageBox } from 'element-plus'
import type { StorageMode } from '~/base/api/attachment'
import type { StorageState } from '~/base/api/systemConfig'
import { saveStorage, storage, switchStorage, testStorage } from '~/base/api/systemConfig'

const emit = defineEmits<{
  changed: [
  ]
}>()

const { globalTrans: t } = useTrans()

const state = ref<StorageState>()
const driver = ref<StorageMode>('local')
const fields = ref<Record<string, string>>({})
const busy = ref(false)
const dirty = ref(false)
const names = computed<Record<StorageMode, string>>(() => ({ local: t('baseSystemConfig.local'), oss: t('baseSystemConfig.oss'), qiniu: t('baseSystemConfig.qiniu'), cos: t('baseSystemConfig.cos') }))
const definitions = computed<Record<StorageMode, {
  key: string
  label: string
  hint?: string
  secret?: boolean
  location?: boolean
}[]>>(() => ({
  local: [{ key: 'domain', label: t('baseSystemConfig.localUrl'), hint: t('baseSystemConfig.localUrlHint') }],
  oss: [{ key: 'access_id', label: 'AccessKey ID', secret: true }, { key: 'access_secret', label: 'AccessKey Secret', secret: true }, { key: 'bucket', label: 'Bucket', location: true }, { key: 'endpoint', label: 'Endpoint', location: true }, { key: 'domain', label: t('baseSystemConfig.ossUrl'), hint: t('baseSystemConfig.ossUrlHint') }],
  qiniu: [{ key: 'access_key', label: 'AccessKey', secret: true }, { key: 'secret_key', label: 'SecretKey', secret: true }, { key: 'bucket', label: 'Bucket', location: true }, { key: 'domain', label: t('baseSystemConfig.qiniuUrl'), hint: t('baseSystemConfig.qiniuUrlHint') }],
  cos: [{ key: 'secret_id', label: 'SecretId', secret: true }, { key: 'secret_key', label: 'SecretKey', secret: true }, { key: 'bucket', label: t('baseSystemConfig.bucketAppid'), location: true }, { key: 'region', label: 'Region', location: true }, { key: 'domain', label: t('baseSystemConfig.cosUrl'), hint: t('baseSystemConfig.cosUrlHint') }],
}))
const current = computed(() => state.value?.configs[driver.value])
const ossDefaultUrl = computed(() => {
  const bucket = fields.value.bucket?.trim() ?? ''
  const endpoint = (fields.value.endpoint?.trim() ?? '').replace(/^https:\/\//, '').toLowerCase()
  if (!/^[a-z0-9][a-z0-9-]{1,62}[a-z0-9]$/.test(bucket) || !/^oss-[a-z0-9-]+\.aliyuncs\.com$/.test(endpoint) || endpoint.includes('-internal.')) {
    return ''
  }
  return `https://${bucket}.${endpoint}`
})
function apply(data: StorageState) {
  state.value = data
  fields.value = { ...data.configs[driver.value].fields }
  dirty.value = false
}
async function load() {
  busy.value = true
  try {
    apply((await storage()).data)
  }
  finally {
    busy.value = false
  }
}
async function choose(value: string | number) {
  if (dirty.value) {
    try {
      await ElMessageBox.confirm(t('baseSystemConfig.changeUnsaved'), t('baseSystemConfig.changeStorage'))
    }
    catch {
      return
    }
  }
  driver.value = value as StorageMode
  if (state.value) {
    apply(state.value)
  }
}
async function run(action: 'save' | 'test' | 'switch') {
  if (!current.value || !state.value || busy.value) {
    return
  }
  if (action !== 'save' && dirty.value) {
    ElMessage.warning(t('baseSystemConfig.saveBeforeTest'))
    return
  }
  if (action === 'switch') {
    try {
      await ElMessageBox.confirm(t('baseSystemConfig.switchConfirm', { name: names.value[driver.value] }), t('baseSystemConfig.changeDefault'))
    }
    catch {
      return
    }
  }
  busy.value = true
  try {
    const revision = current.value.revision
    if (action === 'save') {
      const submitted = { ...fields.value }
      for (const field of definitions.value[driver.value]) {
        if (field.secret && !submitted[field.key]) {
          delete submitted[field.key]
        }
      }
      apply((await saveStorage(driver.value, revision, submitted)).data)
      ElMessage.success(t('baseSystemConfig.storageSaved'))
    }
    else if (action === 'test') {
      apply((await testStorage(driver.value, revision)).data)
      if (current.value?.test?.status === 'passed') {
        ElMessage.success(t('baseSystemConfig.testPassed'))
      }
      else {
        ElMessage.warning(t('baseSystemConfig.testFailedHint'))
      }
    }
    else {
      apply((await switchStorage(driver.value, revision, state.value.group_revision)).data)
      ElMessage.success(t('baseSystemConfig.defaultChanged'))
    }
    emit('changed')
  }
  finally {
    busy.value = false
  }
}
onMounted(load)
defineExpose({ hasUnsaved: () => dirty.value, discard: () => {
  if (state.value) {
    apply(state.value)
  }
} })
</script>

<template>
  <el-card v-loading="busy" shadow="never" class="mt-6">
    <template #header>
      <strong>{{ t('baseSystemConfig.storage') }}</strong><span v-if="state" class="ml-4">{{ t('baseSystemConfig.defaultNow') }} {{ names[state.driver] }}</span>
    </template>
    <el-alert v-if="state && !state.encryption_available" :title="t('baseSystemConfig.missingKey')" type="warning" :closable="false" class="mb-4" />
    <el-tabs :model-value="driver" @tab-change="choose">
      <el-tab-pane v-for="(name, value) in names" :key="value" :name="value" :label="name" />
    </el-tabs>
    <div v-if="current" class="max-w-3xl">
      <div class="mb-4 flex flex-wrap gap-2">
        <el-tag v-if="driver === state?.driver">
          {{ t('baseSystemConfig.default') }}
        </el-tag>
        <el-tag v-if="current.locked" type="warning">
          {{ t('baseSystemConfig.locked') }}
        </el-tag>
        <el-tag v-if="current.test" :type="current.test.status === 'passed' && !current.test.expired ? 'success' : 'info'">
          {{ current.test.expired ? t('baseSystemConfig.expired') : current.test.status === 'passed' ? t('baseSystemConfig.passed') : t('baseSystemConfig.failed') }}
        </el-tag>
        <span class="text-gray-5">{{ t('baseSystemConfig.version') }} {{ current.revision }}</span>
      </div>
      <el-alert v-if="driver !== 'local'" :title="t('baseSystemConfig.privateBucketTitle')" :description="t('baseSystemConfig.privateBucketHelp')" type="info" :closable="false" show-icon class="mb-4" />
      <el-alert v-if="current.error" :title="current.error" type="error" :closable="false" class="mb-4" />
      <el-alert v-if="current.locked" :title="t('baseSystemConfig.locationHelp')" type="info" :closable="false" class="mb-4" />
      <el-form label-width="180px" :disabled="busy">
        <el-form-item v-if="driver === 'local'" :label="t('baseSystemConfig.localRoot')">
          <el-input :model-value="current.root" disabled />
        </el-form-item>
        <el-form-item v-for="field in definitions[driver]" :key="field.key" :label="field.label">
          <div class="w-full">
            <el-input v-model="fields[field.key]" :disabled="Boolean(field.location && current.locked)" :type="field.secret ? 'password' : 'text'" :show-password="field.secret" :placeholder="field.secret && current.secrets[field.key] ? t('baseSystemConfig.secretHint') : field.hint ?? ''" autocomplete="off" @input="dirty = true" />
            <p v-if="driver === 'oss' && field.key === 'domain' && !fields.domain?.trim() && ossDefaultUrl" class="mt-1 break-all text-xs text-gray-5">
              {{ t('baseSystemConfig.ossDefaultUrl', { url: ossDefaultUrl }) }}
            </p>
            <p v-if="driver === 'qiniu' && field.key === 'domain'" class="mt-1 text-xs text-gray-5">
              {{ t('baseSystemConfig.qiniuPrivateDomainHelp') }}
            </p>
          </div>
        </el-form-item>
      </el-form>
      <div class="flex gap-3">
        <el-button v-auth="['system:storage:update']" type="primary" :disabled="busy || (driver !== 'local' && !state?.encryption_available)" @click="run('save')">
          {{ t('baseSystemConfig.saveParameters') }}
        </el-button>
        <el-button v-auth="['system:storage:test']" :disabled="busy || dirty || !current.is_set" @click="run('test')">
          {{ t('baseSystemConfig.test') }}
        </el-button>
        <el-button v-auth="['system:storage:switch']" :disabled="busy || dirty || driver === state?.driver || current.test?.status !== 'passed' || current.test?.expired" @click="run('switch')">
          {{ t('baseSystemConfig.setDefault') }}
        </el-button>
      </div>
    </div>
  </el-card>
</template>
