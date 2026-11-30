/**
 * MineAdmin is committed to providing solutions for quickly building web applications
 * Please view the LICENSE file that was distributed with this source code,
 * For the full copyright and license information.
 * Thank you very much for using MineAdmin.
 *
 * @Author X.Mo<root@imoi.cn>
 * @Link   https://github.com/mineadmin
 */
import type { AxiosInstance, AxiosRequestConfig, AxiosResponse } from 'axios'
import axios from 'axios'
import Message from 'vue-m-message'
import { useDebounceFn } from '@vueuse/core'
import { useNProgress } from '@vueuse/integrations/useNProgress'
import useCache from '@/hooks/useCache.ts'
import { ResultCode } from './ResultCode.ts'

declare module 'axios' {
  interface AxiosRequestConfig {
    silentError?: boolean
  }
}

const { isLoading } = useNProgress()
const cache = useCache()
const requestList = ref<Array<(error?: unknown) => void>>([])
const isRefreshToken = ref<boolean>(false)

function createHttp(baseUrl: string | null = null, config: AxiosRequestConfig = {}): AxiosInstance {
  const env = import.meta.env
  return axios.create({
    baseURL: baseUrl ?? (env.VITE_OPEN_PROXY === 'true' ? env.VITE_PROXY_PREFIX : env.VITE_APP_API_BASEURL),
    timeout: 1000 * 5,
    responseType: 'json',
    ...config,
  })
}

const http: AxiosInstance = createHttp()

http.interceptors.request.use(

  async (config) => {
    isLoading.value = true
    const userStore = useUserStore()
    /**
     * 全局拦截请求发送前提交的参数
     */
    if (userStore.isLogin && config.headers) {
      config.headers = Object.assign({
        'Authorization': `Bearer ${userStore.token}`,
        'Accept-Language': userStore.getLanguage(),
      }, config.headers)
    }

    await usePluginStore().callHooks('networkRequest', config)
    return config
  },
)

let isLogout = false

http.interceptors.response.use(
  async (response: AxiosResponse): Promise<any> => {
    isLoading.value = false
    const userStore = useUserStore()
    await usePluginStore().callHooks('networkResponse', response)
    const config = response.config

    const responseType = config.responseType ?? response.request?.responseType
    if (responseType === 'blob' || responseType === 'arraybuffer') {
      const contentType = (response.headers?.['content-type'] ?? response.data?.type ?? '').split(';')[0].trim().toLowerCase()
      if (contentType === 'application/json' || contentType.endsWith('+json')) {
        // 二进制请求的 JSON 错误也必须进入下方的会话刷新与业务错误处理。
        const json = response.data instanceof Blob ? await response.data.text() : new TextDecoder().decode(response.data)
        response.data = JSON.parse(json)
      }
      else {
      // 正常的文件下载响应
        const disposition = response.headers['content-disposition']
        let fileName = '未命名文件'
        if (disposition) {
          const match = disposition.match(/filename[^;=\n]*=((['"]).*?\2|[^;\n]*)/)
          if (match && match[1]) {
            fileName = decodeURIComponent(match[1].replace(/['"]/g, ''))
          }
        }

        return Promise.resolve({
          data: response.data,
          fileName,
          headers: response.headers,
        })
      }
    }

    if (response?.data?.code === ResultCode.SUCCESS) {
      return Promise.resolve(response.data)
    }
    else {
      switch (response?.data?.code) {
        case ResultCode.UNAUTHORIZED:
        {
          const logout = async () => {
            if (isLogout === false) {
              isLogout = true
              setTimeout(() => isLogout = false, 5000)
              Message.error(response?.data?.message ?? '登录已过期', { zIndex: 9999 })
              await useUserStore().logout()
            }
          }
          const rejectWaitingRequests = (error: unknown) => {
            requestList.value.forEach(cb => cb(error))
            requestList.value = []
          }
          // 检查token是否需要刷新
          if (userStore.isLogin && !isRefreshToken.value) {
            isRefreshToken.value = true
            try {
              if (!cache.get('refresh_token')) {
                rejectWaitingRequests(response.data)
                await logout()
                break
              }
              const refreshTokenResponse = await createHttp(null, {
                headers: {
                  Authorization: `Bearer ${cache.get('refresh_token')}`,
                },
              }).post('/admin/passport/refresh')

              if (refreshTokenResponse.data.code !== 200) {
                rejectWaitingRequests(refreshTokenResponse.data)
                await logout()
                break
              }
              else {
                const { data } = refreshTokenResponse.data
                userStore.token = data.access_token
                cache.set('token', data.access_token)
                cache.set('expire', useDayjs().unix() + data.expire_at, { exp: data.expire_at })
                cache.set('refresh_token', data.refresh_token)

                config.headers!.Authorization = `Bearer ${userStore.token}`
                requestList.value.forEach(cb => cb())
                requestList.value = []
                return http(config)
              }
            }
            catch (e: unknown) {
              rejectWaitingRequests(e)
              await logout()
              break
            }
            finally {
              rejectWaitingRequests(response.data)
              isRefreshToken.value = false
            }
          }
          else if (userStore.isLogin && isRefreshToken.value) {
            return new Promise((resolve, reject) => {
              requestList.value.push((error) => {
                if (error !== undefined) {
                  reject(error)
                  return
                }
                config.headers!.Authorization = `Bearer ${cache.get('token')}`
                resolve(http(config))
              })
            })
          }
          else {
            await logout()
            break
          }
        }
        case ResultCode.DISABLED: {
          Message.error(response?.data?.message ?? '账号已被禁用', { zIndex: 9999 })
          await useUserStore().logout()
          break
        }
        default:
          if (!config.silentError) {
            Message.error(response?.data?.message ?? '服务器错误', { zIndex: 9999 })
          }
          break
      }

      return Promise.reject(response.data ? response.data : null)
    }
  },
  async (error: any) => {
    isLoading.value = false
    const serverError = useDebounceFn(async () => {
      if (error && error.response && error.response.status === 500 && !error.config?.silentError) {
        Message.error(error.message ?? '服务器错误', { zIndex: 9999 })
      }
    }, 3000, { maxWait: 5000 })
    await serverError()
    return Promise.reject(error)
  },
)

export default {
  http,
  createHttp,
}
