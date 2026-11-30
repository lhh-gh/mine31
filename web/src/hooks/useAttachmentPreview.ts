import type { MaybeRefOrGetter } from 'vue'
import { onScopeDispose, ref, toValue, watch } from 'vue'
import type { PreviewSource } from '@/utils/attachmentPreview'
import { createAttachmentPreviewCache } from '@/utils/attachmentPreview'
import { readPreview } from '~/base/api/attachment'
import hasAuth from '@/utils/permission/hasAuth'

export function useAttachmentPreview(sources: MaybeRefOrGetter<PreviewSource[]>) {
  const version = ref(0)
  const user = useUserStore()
  const cache = createAttachmentPreviewCache(readPreview, () => version.value++)
  watch(
    () => ({
      sources: toValue(sources),
      allowed: user.isLogin && hasAuth('dataCenter:attachment:list') && hasAuth('dataCenter:attachment:read'),
      identity: `${user.isLogin}:${user.getUserInfo()?.id ?? ''}`,
    }),
    state => cache.sync(state.sources, state.allowed, state.identity),
    { immediate: true, deep: true },
  )
  onScopeDispose(cache.clear)
  return (source: PreviewSource) => {
    void version.value
    return cache.get(source)
  }
}
