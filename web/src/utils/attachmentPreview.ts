import type { AttachmentVo } from '~/base/api/attachment'

export type PreviewSource = string | Pick<AttachmentVo, 'id' | 'url' | 'storage_mode'>

interface PreviewEntry {
  controller: AbortController
  url?: string
  owned?: boolean
}

let active = 0
const waiting: Array<() => void> = []

async function limited<T>(task: () => Promise<T>): Promise<T> {
  if (active < 4) {
    active++
  }
  else {
    await new Promise<void>(resolve => waiting.push(resolve))
  }
  try {
    return await task()
  }
  finally {
    const next = waiting.shift()
    if (next) {
      next()
    }
    else {
      active--
    }
  }
}

function resource(source: PreviewSource) {
  return typeof source === 'string' ? { url: source } : source
}

function key(source: PreviewSource) {
  const item = resource(source)
  return `${item.id ?? ''}:${item.storage_mode ?? ''}:${item.url ?? ''}`
}

/** 每个组件拥有展示缓存；分页、权限变更、退出和卸载时释放，不写入业务值。 */
export function createAttachmentPreviewCache(
  read: (target: { id: number } | { url: string }, signal: AbortSignal) => Promise<{ data: Blob }>,
  changed: () => void,
  objectUrls = URL,
) {
  const entries = new Map<string, PreviewEntry>()
  let session = ''

  function remove(cacheKey: string, entry: PreviewEntry) {
    entry.controller.abort()
    if (entry.owned && entry.url) {
      objectUrls.revokeObjectURL(entry.url)
    }
    entries.delete(cacheKey)
  }

  function clear() {
    entries.forEach((entry, cacheKey) => remove(cacheKey, entry))
    changed()
  }

  function sync(sources: PreviewSource[], allowed: boolean, identity: string) {
    const scope = `${identity}:${allowed}`
    if (session !== scope) {
      clear()
      session = scope
    }
    const retained = new Set(sources.map(key))
    entries.forEach((entry, cacheKey) => {
      if (!retained.has(cacheKey)) {
        remove(cacheKey, entry)
      }
    })
    for (const source of sources) {
      const item = resource(source)
      const cacheKey = key(source)
      if (entries.has(cacheKey)) {
        continue
      }
      const entry: PreviewEntry = { controller: new AbortController() }
      entries.set(cacheKey, entry)
      if (item.storage_mode === 'local' || item.url?.startsWith('blob:')) {
        entry.url = item.url
        continue
      }
      if (!allowed || (!item.id && !item.url)) {
        continue
      }
      void limited(async () => {
        const signal = entry.controller.signal
        if (signal.aborted) {
          return
        }
        try {
          const result = await read(item.id ? { id: item.id } : { url: item.url! }, signal)
          if (!signal.aborted && result.data.type.startsWith('image/')) {
            entry.url = objectUrls.createObjectURL(result.data)
            entry.owned = true
          }
        }
        catch (error) {
          // 只有未登记的旧公开 URL 保留直链。已登记云附件失败时保持占位。
          if (!signal.aborted && !item.id && !item.storage_mode && (error as { code?: number })?.code === 404
            && /^(?:https?:\/\/|\/(?!\/))/i.test(item.url ?? '')) {
            entry.url = item.url
          }
        }
        finally {
          if (!signal.aborted) {
            changed()
          }
        }
      })
    }
    changed()
  }

  return { sync, clear, get: (source: PreviewSource) => entries.get(key(source))?.url }
}
