<script setup lang="ts">
import type { ConfigItem } from '~/base/api/systemConfig'
import useUploadPolicyStore from '@/store/modules/useUploadPolicyStore'
import hasAuth from '@/utils/permission/hasAuth'

defineProps<{
  item: Pick<ConfigItem, 'input_type' | 'options'>
  disabled?: boolean
  sensitive?: boolean
  suffixList?: boolean
}>()
const { globalTrans: t } = useTrans()

const model = defineModel<unknown>()
const policy = useUploadPolicyStore()
onMounted(() => {
  if (hasAuth(['dataCenter:attachment:upload'])) {
    void policy.refresh().catch(() => {})
  }
})
const text = computed({
  get: () => typeof model.value === 'string' ? model.value : '',
  set: (value: string) => { model.value = value },
})
const number = computed({
  get: () => typeof model.value === 'number' ? model.value : 0,
  set: (value: number | undefined) => { model.value = value ?? 0 },
})
const flag = computed({
  get: () => model.value === true,
  set: (value: boolean) => { model.value = value },
})
const choices = computed({
  get: () => Array.isArray(model.value) ? model.value as string[] : [],
  set: (value: string[]) => { model.value = value },
})
</script>

<template>
  <el-input v-if="suffixList" v-model="text" :disabled="disabled" :placeholder="t('baseSystemConfig.suffixHint')" maxlength="10000" />
  <el-input v-else-if="item.input_type === 'text'" v-model="text" :disabled="disabled" :type="sensitive ? 'password' : 'text'" :show-password="sensitive" maxlength="10000" />
  <el-input v-else-if="['textarea', 'json', 'array'].includes(item.input_type)" v-model="text" :disabled="disabled" type="textarea" :rows="4" :placeholder="t('baseSystemConfig.jsonHint')" />
  <el-input-number v-else-if="item.input_type === 'number'" v-model="number" :disabled="disabled" />
  <el-switch v-else-if="item.input_type === 'switch'" v-model="flag" :disabled="disabled" />
  <el-select v-else-if="item.input_type === 'select'" v-model="text" :disabled="disabled" class="w-full">
    <el-option v-for="option in item.options" :key="option.value" :label="option.label" :value="option.value" />
  </el-select>
  <el-radio-group v-else-if="item.input_type === 'radio'" v-model="text" :disabled="disabled">
    <el-radio v-for="option in item.options" :key="option.value" :value="option.value">
      {{ option.label }}
    </el-radio>
  </el-radio-group>
  <el-checkbox-group v-else-if="item.input_type === 'checkbox'" v-model="choices" :disabled="disabled">
    <el-checkbox v-for="option in item.options" :key="option.value" :value="option.value">
      {{ option.label }}
    </el-checkbox>
  </el-checkbox-group>
  <div v-else-if="item.input_type === 'image'" class="w-full">
    <ma-upload-image v-if="!disabled && hasAuth(['dataCenter:attachment:upload'])" v-model="text" :limit="1" :file-size="policy.imageSize" :file-type="policy.imageTypes" />
    <el-input v-model="text" :disabled="disabled" :placeholder="t('baseSystemConfig.imageHint')" class="mt-2" />
  </div>
</template>
