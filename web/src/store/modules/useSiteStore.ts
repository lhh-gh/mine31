import axios from 'axios'
import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import type { ResponseStruct } from '#/global'

export interface SiteConfig {
  site_name: string
  site_logo: string
  site_desc: string
  site_keywords: string
  site_record_number: string
  site_copyright: string
  revision: number
}
const defaults: SiteConfig = {
  site_name: import.meta.env.VITE_APP_TITLE || 'MineAdmin',
  site_logo: '',
  site_desc: '',
  site_keywords: '',
  site_record_number: '',
  site_copyright: '',
  revision: 0,
}
const publicHttp = axios.create({
  baseURL: import.meta.env.VITE_OPEN_PROXY === 'true' ? import.meta.env.VITE_PROXY_PREFIX : import.meta.env.VITE_APP_API_BASEURL,
  timeout: 4000,
})
export default defineStore('site', () => {
  const site = ref<SiteConfig>({ ...defaults })
  const name = computed(() => site.value.site_name || defaults.site_name)
  const checkedAt = ref(0)
  const routeTitle = ref('')
  let pending: Promise<void> | undefined
  let initialized = false
  function apply() {
    document.title = routeTitle.value ? `${name.value} - ${routeTitle.value}` : name.value
    for (const [key, content] of Object.entries({ description: site.value.site_desc, keywords: site.value.site_keywords })) {
      let meta = document.querySelector<HTMLMetaElement>(`meta[name="${key}"]`)
      if (!meta) {
        meta = document.createElement('meta')
        meta.name = key
        document.head.append(meta)
      }
      meta.content = content
    }
  }
  function setRouteTitle(title: string) {
    routeTitle.value = title
    apply()
  }
  function refresh(force = false): Promise<void> {
    if (pending) {
      return force ? pending.then(() => refresh(true)) : pending
    }
    if (!force && Date.now() - checkedAt.value < 60000) {
      return Promise.resolve()
    }
    pending = (async () => {
      try {
        const response = await publicHttp.get<ResponseStruct<SiteConfig>>('/api/site/config')
        if (response.data.code === 200) {
          site.value = { ...defaults, ...response.data.data }
          apply()
        }
      }
      catch {
        // 保留已获取配置或静态默认值，站点读取失败不阻断登录。
      }
      finally {
        checkedAt.value = Date.now()
        pending = undefined
      }
    })()
    return pending
  }
  function init() {
    if (initialized) {
      return
    }
    initialized = true
    apply()
    void refresh()
    window.addEventListener('focus', () => {
      void refresh()
    })
    document.addEventListener('visibilitychange', () => {
      if (document.visibilityState === 'visible') {
        void refresh()
      }
    })
  }
  return { site, name, refresh, init, setRouteTitle }
})
