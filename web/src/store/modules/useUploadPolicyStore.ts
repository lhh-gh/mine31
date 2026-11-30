import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import type { ResponseStruct } from '#/global'

export interface UploadPolicy {
  upload_allow_image: string[]
  upload_allow_file: string[]
  upload_image_max_size: number
  upload_file_max_size: number
  revision: number
}
const imageMimes: Record<string, string> = {
  jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', gif: 'image/gif', webp: 'image/webp',
}
export default defineStore('uploadPolicy', () => {
  const policy = ref<UploadPolicy>()
  const imageTypes = computed(() => policy.value?.upload_allow_image.map(suffix => imageMimes[suffix]).filter(Boolean) ?? Object.values(imageMimes))
  const imageSize = computed(() => (policy.value?.upload_image_max_size ?? 5) * 1048576)
  let pending: Promise<void> | undefined
  let checkedAt = 0
  function refresh(force = false): Promise<void> {
    if (pending) {
      return force ? pending.then(() => refresh(true)) : pending
    }
    if (!force && Date.now() - checkedAt < 60000) {
      return Promise.resolve()
    }
    pending = (async () => {
      try {
        policy.value = (await useHttp().get<unknown, ResponseStruct<UploadPolicy>>('/admin/attachment/policy')).data
        checkedAt = Date.now()
      }
      finally {
        pending = undefined
      }
    })()
    return pending
  }
  return { policy, imageTypes, imageSize, refresh }
})
