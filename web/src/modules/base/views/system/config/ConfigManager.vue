<script setup lang="ts">
import { ElMessage, ElMessageBox } from 'element-plus'
import type { ConfigGroup, ConfigItem } from '~/base/api/systemConfig'
import { createGroup, createItem, deleteGroup, deleteItem, items, updateGroup, updateItem } from '~/base/api/systemConfig'
import ConfigField from './ConfigField.vue'

const props = defineProps<{
  groups: ConfigGroup[]
  initialGroup: number
}>()
const emit = defineEmits<{
  changed: [
  ]
}>()

const { globalTrans: t } = useTrans()

const groupId = ref(props.initialGroup)
const page = ref(1)
const total = ref(0)
const rows = ref<ConfigItem[]>([])
const loading = ref(false)
const saving = ref(false)
const dialog = ref(false)
const kind = ref<'group' | 'item'>('item')
const editing = ref<ConfigGroup | ConfigItem>()
const draft = ref<Record<string, any>>({})
const optionsText = ref('[]')
const replaceSecret = ref(false)
const initialDraft = ref('')
const previewOptions = computed(() => {
  try {
    const parsed = JSON.parse(optionsText.value)
    return Array.isArray(parsed) ? parsed : []
  }
  catch {
    return []
  }
})
async function closeDialog(done: () => void) {
  if (saving.value) {
    return
  }
  if (JSON.stringify([draft.value, optionsText.value, replaceSecret.value]) !== initialDraft.value) {
    try {
      await ElMessageBox.confirm(t('baseSystemConfig.closeUnsaved'), t('baseSystemConfig.closeEdit'))
    }
    catch {
      return
    }
  }
  done()
}
const inputs = computed(() => ({ text: t('baseSystemConfig.text'), textarea: t('baseSystemConfig.textarea'), number: t('baseSystemConfig.number'), select: t('baseSystemConfig.select'), radio: t('baseSystemConfig.radio'), checkbox: t('baseSystemConfig.checkbox'), switch: t('baseSystemConfig.switch'), image: t('baseSystemConfig.image'), json: t('baseSystemConfig.json'), array: t('baseSystemConfig.array') }))
const selectedGroup = computed(() => props.groups.find(group => group.id === groupId.value))
async function load() {
  if (!groupId.value) {
    return
  }
  loading.value = true
  try {
    const result = (await items(groupId.value, page.value)).data
    rows.value = result.list
    total.value = result.total
  }
  finally {
    loading.value = false
  }
}
watch(groupId, () => {
  page.value = 1
  void load()
})
watch(() => props.groups, () => {
  if (!props.groups.some(group => group.id === groupId.value)) {
    groupId.value = props.groups[0]?.id ?? 0
  }
})
onMounted(load)
function emptyValue(input: string): unknown {
  if (input === 'number') {
    return 0
  }
  if (input === 'switch') {
    return false
  }
  if (input === 'checkbox') {
    return []
  }
  if (input === 'array') {
    return '[]'
  }
  if (input === 'json') {
    return '{}'
  }
  return ''
}
function open(type: 'group' | 'item', row?: ConfigGroup | ConfigItem) {
  kind.value = type
  editing.value = row
  replaceSecret.value = false
  draft.value = row
    ? { ...row }
    : type === 'group'
      ? { code: '', name: '', sort: 0, remark: '' }
      : { group_id: groupId.value, key: '', name: '', input_type: 'text', options: [], sort: 0, remark: '', is_sensitive: false, value: '' }
  if (type === 'item') {
    const item = row as ConfigItem | undefined
    optionsText.value = JSON.stringify(item?.options ?? [], null, 2)
    if (item?.is_sensitive) {
      draft.value.value = emptyValue(item.input_type)
    }
    else if (['json', 'array'].includes(draft.value.input_type)) {
      draft.value.value = JSON.stringify(item?.value ?? (draft.value.input_type === 'json' ? {} : []), null, 2)
    }
  }
  initialDraft.value = JSON.stringify([draft.value, optionsText.value, replaceSecret.value])
  dialog.value = true
}
function changeInput(input: string) {
  draft.value.value = emptyValue(input)
}
async function submit() {
  if (!draft.value.name || (kind.value === 'group' ? !draft.value.code : !draft.value.key)) {
    ElMessage.warning(t('baseSystemConfig.required'))
    return
  }
  const data = { ...draft.value }
  try {
    if (kind.value === 'item') {
      data.options = ['select', 'radio', 'checkbox'].includes(data.input_type) ? JSON.parse(optionsText.value) : []
      if (editing.value && data.is_sensitive && !replaceSecret.value) {
        delete data.value
      }
      else if (['json', 'array'].includes(data.input_type)) {
        data.value = JSON.parse(data.value)
      }
    }
  }
  catch {
    ElMessage.error(t('baseSystemConfig.jsonOptionsError'))
    return
  }
  saving.value = true
  try {
    if (editing.value) {
      data.expected_revision = editing.value.revision
    }
    if (kind.value === 'group') {
      if (editing.value) {
        await updateGroup(editing.value.id, data)
      }
      else {
        await createGroup(data)
      }
    }
    else if (editing.value) {
      await updateItem(editing.value.id, data)
    }
    else {
      await createItem(data)
    }
    dialog.value = false
    ElMessage.success(t('baseSystemConfig.saveDone'))
    emit('changed')
    await load()
  }
  finally {
    saving.value = false
  }
}
async function remove(type: 'group' | 'item', row: ConfigGroup | ConfigItem) {
  try {
    await ElMessageBox.confirm(t('baseSystemConfig.deleteConfirm', { name: row.name }), t('baseSystemConfig.deleteTitle'))
  }
  catch {
    return
  }
  saving.value = true
  try {
    if (type === 'group') {
      await deleteGroup(row.id, row.revision)
    }
    else {
      await deleteItem(row.id, row.revision)
    }
    ElMessage.success(t('baseSystemConfig.deleted'))
    emit('changed')
    await load()
  }
  finally {
    saving.value = false
  }
}
</script>

<template>
  <div>
    <div class="mb-4 flex flex-wrap items-center gap-2">
      <el-select v-model="groupId" class="w-48">
        <el-option v-for="group in groups" :key="group.id" :label="group.name" :value="group.id" />
      </el-select>
      <el-button v-auth="['system:config:group:save']" @click="open('group')">
        {{ t('baseSystemConfig.addGroup') }}
      </el-button>
      <el-button v-if="selectedGroup" v-auth="['system:config:group:update']" @click="open('group', selectedGroup)">
        {{ t('baseSystemConfig.editGroup') }}
      </el-button>
      <el-button v-if="selectedGroup && !selectedGroup.is_builtin" v-auth="['system:config:group:delete']" :disabled="saving" type="danger" plain @click="remove('group', selectedGroup)">
        {{ t('baseSystemConfig.deleteGroup') }}
      </el-button>
      <el-button v-auth="['system:config:item:save']" :disabled="!groupId" type="primary" @click="open('item')">
        {{ t('baseSystemConfig.addItem') }}
      </el-button>
    </div>
    <el-alert :title="t('baseSystemConfig.definitionHelp')" type="info" :closable="false" class="mb-4" />
    <el-table v-loading="loading" :data="rows">
      <el-table-column prop="name" :label="t('baseSystemConfig.name')" />
      <el-table-column prop="key" :label="t('baseSystemConfig.key')" min-width="200" />
      <el-table-column prop="input_type" :label="t('baseSystemConfig.control')" />
      <el-table-column prop="sort" :label="t('baseSystemConfig.sort')" width="80" />
      <el-table-column :label="t('baseSystemConfig.attributes')">
        <template #default="{ row }">
          <el-tag v-if="row.is_builtin">
            {{ t('baseSystemConfig.builtin') }}
          </el-tag><el-tag v-if="row.is_sensitive" type="warning">
            {{ t('baseSystemConfig.sensitive') }}
          </el-tag>
        </template>
      </el-table-column>
      <el-table-column :label="t('baseSystemConfig.actions')" width="160">
        <template #default="{ row }">
          <template v-if="!row.is_builtin">
            <el-button v-auth="['system:config:item:update']" link type="primary" @click="open('item', row as ConfigItem)">
              {{ t('baseSystemConfig.edit') }}
            </el-button>
            <el-button v-auth="['system:config:item:delete']" link type="danger" :disabled="saving" @click="remove('item', row as ConfigItem)">
              {{ t('baseSystemConfig.delete') }}
            </el-button>
          </template>
          <span v-else class="text-gray-5">{{ t('baseSystemConfig.protected') }}</span>
        </template>
      </el-table-column>
    </el-table>
    <el-pagination v-model:current-page="page" :total="total" :page-size="20" layout="prev, pager, next, total" class="mt-4" @current-change="load" />
    <el-dialog v-model="dialog" :title="t('baseSystemConfig.editorTitle', { action: editing ? t('baseSystemConfig.edit') : t('baseSystemConfig.add'), kind: kind === 'group' ? t('baseSystemConfig.group') : t('baseSystemConfig.item') })" width="min(680px, 95vw)" append-to-body :close-on-click-modal="false" :close-on-press-escape="!saving" :show-close="!saving" :before-close="closeDialog">
      <el-form label-width="110px" :disabled="saving">
        <el-form-item :label="t('baseSystemConfig.name')" required>
          <el-input v-model="draft.name" maxlength="100" />
        </el-form-item>
        <el-form-item v-if="kind === 'group'" :label="t('baseSystemConfig.groupCode')" required>
          <el-input v-model="draft.code" :disabled="Boolean(editing)" :placeholder="t('baseSystemConfig.identifierHint')" />
        </el-form-item>
        <template v-else>
          <el-form-item :label="t('baseSystemConfig.itemKey')" required>
            <el-input v-model="draft.key" :disabled="Boolean(editing)" :placeholder="t('baseSystemConfig.identifierHint')" />
          </el-form-item>
          <el-form-item :label="t('baseSystemConfig.belongsGroup')">
            <el-select v-model="draft.group_id">
              <el-option v-for="group in groups" :key="group.id" :label="group.name" :value="group.id" />
            </el-select>
          </el-form-item>
          <el-form-item :label="t('baseSystemConfig.controlType')">
            <el-select v-model="draft.input_type" @change="changeInput">
              <el-option v-for="(label, value) in inputs" :key="value" :label="label" :value="value" />
            </el-select>
          </el-form-item>
          <el-form-item v-if="['select', 'radio', 'checkbox'].includes(draft.input_type)" :label="t('baseSystemConfig.options')">
            <el-input v-model="optionsText" type="textarea" :rows="4" placeholder="[{&quot;label&quot;:&quot;名称&quot;,&quot;value&quot;:&quot;标识&quot;}]" />
          </el-form-item>
          <el-form-item :label="t('baseSystemConfig.sensitiveConfig')">
            <el-switch v-model="draft.is_sensitive" :disabled="Boolean(editing && (editing as ConfigItem).is_sensitive)" />
          </el-form-item>
          <el-form-item v-if="editing && draft.is_sensitive" :label="t('baseSystemConfig.replaceValue')">
            <el-checkbox v-model="replaceSecret">
              {{ t('baseSystemConfig.keepSecret') }}
            </el-checkbox>
          </el-form-item>
          <el-form-item v-if="!editing || !draft.is_sensitive || replaceSecret" :label="t('baseSystemConfig.value')">
            <ConfigField v-model="draft.value" :item="{ input_type: draft.input_type, options: previewOptions }" :sensitive="draft.is_sensitive" />
          </el-form-item>
        </template>
        <el-form-item :label="t('baseSystemConfig.sort')">
          <el-input-number v-model="draft.sort" :min="-100000" :max="100000" />
        </el-form-item>
        <el-form-item :label="t('baseSystemConfig.remark')">
          <el-input v-model="draft.remark" type="textarea" maxlength="255" />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button :disabled="saving" @click="closeDialog(() => { dialog = false })">
          {{ t('baseSystemConfig.cancel') }}
        </el-button><el-button type="primary" :loading="saving" @click="submit">
          {{ t('baseSystemConfig.save') }}
        </el-button>
      </template>
    </el-dialog>
  </div>
</template>
