import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
// eslint-disable-next-line test/no-import-node-test -- Run this isolated suite with Node's built-in test runner.
import { it } from 'node:test'
import vm from 'node:vm'
import ts from 'typescript'
import { parse } from 'vue/compiler-sfc'

const tick = () => new Promise(resolve => setImmediate(resolve))
const ref = value => ({ value })

function transpile(source) {
  return ts.transpileModule(source, {
    compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022, esModuleInterop: true },
  }).outputText
}

function deferred() {
  let resolve
  const promise = new Promise((finish) => {
    resolve = finish
  })
  return { promise, resolve }
}

function storeHarness(failure, expireInInterceptor = false) {
  const cache = new Map([['token', 'old-access'], ['refresh_token', 'old-refresh'], ['expire', 180]])
  const state = { requests: [], navigations: [], warnings: [], clearedTabs: 0, logoutHooks: 0 }
  let store
  const modules = {
    '@/hooks/useCache.ts': () => ({
      get: (key, fallback) => cache.get(key) ?? fallback,
      set: (key, value) => cache.set(key, value),
      remove: key => cache.delete(key),
    }),
    '@/hooks/auto-imports/useHttp.ts': () => ({
      async post(path) {
        state.requests.push(path)
        assert.equal(cache.has('token'), true)
        if (failure) {
          if (expireInInterceptor) {
            await store.logout()
          }
          throw failure
        }
      },
    }),
    '@/hooks/useMessage.ts': { useMessage: () => ({ warning: message => state.warnings.push(message) }) },
  }
  const sandbox = {
    exports: {},
    require: name => modules[name] ?? {},
    ref,
    computed: callback => ({ get value() { return callback() } }),
    defineStore: (name, setup) => setup(),
    useRouter: () => ({
      currentRoute: ref({ fullPath: '/uc', name: 'uc' }),
      async push(route) { state.navigations.push(route.name) },
    }),
    useSettingStore: () => ({}),
    usePluginStore: () => ({
      async callHooks(name) {
        assert.equal(name, 'logout')
        state.logoutHooks++
      },
    }),
    useTabStore: () => ({ clearTab() { state.clearedTabs++ } }),
    useTrans: key => key,
  }
  const source = readFileSync(new URL('../src/store/modules/useUserStore.ts', import.meta.url), 'utf8')
  vm.runInNewContext(transpile(source), sandbox)
  store = sandbox.exports.default
  return { store, cache, state }
}

it('sign-out clears local credentials after a timeout or server failure and warns once', async () => {
  for (const failure of [new Error('Timeout'), Object.assign(new Error('Server failure'), { response: { status: 500 } })]) {
    const { store, cache, state } = storeHarness(failure)
    await store.signOut()
    assert.equal(store.isLogin.value, false)
    assert.equal(cache.has('token'), false)
    assert.equal(cache.has('refresh_token'), false)
    assert.equal(cache.has('expire'), false)
    assert.deepEqual(state.requests, ['/admin/passport/logout'])
    assert.deepEqual(state.navigations, ['login'])
    assert.deepEqual(state.warnings, ['mineAdmin.userBar.logoutLocalOnly'])
    assert.equal(state.clearedTabs, 1)
    assert.equal(state.logoutHooks, 1)
  }
})

it('successful sign-out revokes on the server before local cleanup without warning', async () => {
  const { store, cache, state } = storeHarness()
  await store.signOut()
  assert.equal(store.isLogin.value, false)
  assert.equal(cache.has('refresh_token'), false)
  assert.deepEqual(state.requests, ['/admin/passport/logout'])
  assert.deepEqual(state.navigations, ['login'])
  assert.equal(state.warnings.length, 0)
})

it('sign-out does not repeat cleanup already completed by the authentication interceptor', async () => {
  const { store, state } = storeHarness(new Error('Session revoked'), true)
  await store.signOut()
  assert.equal(store.isLogin.value, false)
  assert.equal(state.logoutHooks, 1)
  assert.equal(state.clearedTabs, 1)
  assert.deepEqual(state.navigations, ['login'])
  assert.equal(state.warnings.length, 0)
})

function httpHarness(delayLogout = false) {
  const instances = []
  const replayed = []
  const cache = new Map([['refresh_token', 'old-refresh']])
  const state = { logoutCount: 0, refreshCount: 0, messages: [] }
  let finishRefresh
  let failRefresh
  let finishLogout
  const logoutFinished = new Promise((resolve) => {
    finishLogout = resolve
  })
  const refresh = new Promise((resolve, reject) => {
    finishRefresh = resolve
    failRefresh = reject
  })
  const user = {
    token: 'old-access',
    isLogin: true,
    getLanguage: () => 'zh_CN',
    async logout() {
      state.logoutCount++
      if (delayLogout) {
        await logoutFinished
      }
      this.isLogin = false
    },
  }
  const create = () => {
    const client = async (config) => {
      replayed.push(config.headers.Authorization)
      return { code: 200 }
    }
    client.interceptors = {
      request: { use() {} },
      response: { use(handler) { client.response = handler } },
    }
    client.post = () => {
      state.refreshCount++
      return refresh
    }
    instances.push(client)
    return client
  }
  const modules = {
    'axios': { create },
    'vue-m-message': { error: message => state.messages.push(message) },
    '@vueuse/core': { useDebounceFn: callback => callback },
    '@vueuse/integrations/useNProgress': { useNProgress: () => ({ isLoading: ref(false) }) },
    '@/hooks/useCache.ts': () => ({ get: key => cache.get(key), set: (key, value) => cache.set(key, value) }),
    './ResultCode.ts': { ResultCode: { SUCCESS: 200, UNAUTHORIZED: 401, DISABLED: 403 } },
  }
  const sandbox = {
    exports: {},
    require: name => modules[name] ?? assert.fail(`Unexpected import: ${name}`),
    Blob,
    TextDecoder,
    ref,
    __env: {},
    useUserStore: () => user,
    usePluginStore: () => ({ callHooks: async () => {} }),
    useDayjs: () => ({ unix: () => 0 }),
    setTimeout: () => 0,
  }
  const source = readFileSync(new URL('../src/utils/http.ts', import.meta.url), 'utf8').replaceAll('import.meta.env', '__env')
  vm.runInNewContext(transpile(source), sandbox)
  return {
    state,
    cache,
    user,
    replayed,
    finishRefresh,
    failRefresh,
    finishLogout,
    respond: response => instances[0].response(response),
    unauthorized: () => instances[0].response({
      data: { code: 401, message: 'Session revoked' },
      config: { headers: {} },
      request: { responseType: 'json' },
    }),
  }
}

it('revoked refresh rejects every waiting request without replaying or hanging', async () => {
  const harness = httpHarness()
  const first = harness.unauthorized()
  await tick()
  const results = Promise.allSettled([first, harness.unauthorized(), harness.unauthorized()])
  await tick()
  assert.deepEqual(harness.state.messages, [])
  harness.finishRefresh({ data: { code: 401 } })
  assert.deepEqual((await results).map(result => result.status), ['rejected', 'rejected', 'rejected'])
  assert.equal(harness.state.logoutCount, 1)
  assert.equal(harness.state.refreshCount, 1)
  assert.deepEqual(harness.state.messages, ['Session revoked'])
  assert.equal(harness.replayed.length, 0)
  assert.equal((await Promise.allSettled([harness.unauthorized()]))[0].status, 'rejected')
})

it('refresh transport failure rejects waiting requests', async () => {
  const harness = httpHarness()
  const first = harness.unauthorized()
  await tick()
  const results = Promise.allSettled([first, harness.unauthorized()])
  await tick()
  harness.failRefresh(new Error('Connection lost'))
  assert.deepEqual((await results).map(result => result.status), ['rejected', 'rejected'])
  assert.equal(harness.state.logoutCount, 1)
  assert.deepEqual(harness.state.messages, ['Session revoked'])
  assert.equal(harness.replayed.length, 0)
})

it('requests arriving during asynchronous logout also reject', async () => {
  const harness = httpHarness(true)
  const first = harness.unauthorized()
  const firstResult = Promise.allSettled([first])
  await tick()
  harness.finishRefresh({ data: { code: 401 } })
  await tick()
  assert.equal(harness.state.logoutCount, 1)
  const lateResult = Promise.allSettled([harness.unauthorized()])
  harness.finishLogout()
  assert.equal((await firstResult)[0].status, 'rejected')
  assert.equal((await lateResult)[0].status, 'rejected')
  assert.equal(harness.replayed.length, 0)
})

it('successful refresh silently updates credentials and retries all waiting requests', async () => {
  const harness = httpHarness()
  const first = harness.unauthorized()
  await tick()
  const results = Promise.allSettled([first, harness.unauthorized()])
  await tick()
  assert.deepEqual(harness.state.messages, [])
  assert.equal(harness.state.logoutCount, 0)
  harness.finishRefresh({ data: { code: 200, data: { access_token: 'new-access', refresh_token: 'new-refresh', expire_at: 180 } } })
  assert.deepEqual((await results).map(result => result.status), ['fulfilled', 'fulfilled'])
  assert.deepEqual(harness.replayed, ['Bearer new-access', 'Bearer new-access'])
  assert.equal(harness.user.token, 'new-access')
  assert.equal(harness.user.isLogin, true)
  assert.equal(harness.cache.get('token'), 'new-access')
  assert.equal(harness.cache.get('refresh_token'), 'new-refresh')
  assert.equal(harness.cache.get('expire'), 180)
  assert.equal(harness.state.refreshCount, 1)
  assert.equal(harness.state.logoutCount, 0)
  assert.deepEqual(harness.state.messages, [])
})

it('missing refresh token resets refresh state and rejects later requests', async () => {
  const harness = httpHarness()
  harness.cache.delete('refresh_token')
  assert.equal((await Promise.allSettled([harness.unauthorized()]))[0].status, 'rejected')
  assert.equal((await Promise.allSettled([harness.unauthorized()]))[0].status, 'rejected')
  assert.equal(harness.state.refreshCount, 0)
  assert.equal(harness.state.logoutCount, 1)
  assert.deepEqual(harness.state.messages, ['Session revoked'])
})

it('JSON Blob authentication errors refresh once and replay the original binary requests', async () => {
  const harness = httpHarness()
  const response = () => ({
    data: new Blob([JSON.stringify({ code: 401, message: 'Session revoked' })], { type: 'application/json; charset=utf-8' }),
    config: { headers: {}, responseType: 'blob', silentError: true },
    headers: { 'content-type': 'application/json; charset=utf-8' },
  })
  const first = harness.respond(response())
  const second = harness.respond(response())
  await tick()
  assert.equal(harness.state.refreshCount, 1)
  harness.finishRefresh({ data: { code: 200, data: { access_token: 'new-access', refresh_token: 'new-refresh', expire_at: 180 } } })
  await Promise.all([first, second])
  assert.deepEqual(harness.replayed, ['Bearer new-access', 'Bearer new-access'])
  assert.deepEqual(harness.state.messages, [])
})

it('binary JSON responses settle on success, malformed JSON and silent business failure', async () => {
  const harness = httpHarness()
  const response = value => ({
    data: new Blob([value], { type: 'application/json' }),
    config: { headers: {}, responseType: 'blob', silentError: true },
    headers: { 'content-type': 'application/json' },
  })
  assert.equal((await harness.respond(response('{"code":200,"data":[]}'))).code, 200)
  await assert.rejects(harness.respond(response('invalid json')))
  await assert.rejects(harness.respond(response('{"code":404,"message":"Denied"}')), error => error.code === 404)
  assert.deepEqual(harness.state.messages, [])
  const png = new Blob(['image'], { type: 'image/png' })
  assert.equal((await harness.respond({ data: png, config: { responseType: 'blob' }, headers: {} })).data, png)
  const encoded = new TextEncoder().encode('{"code":200,"data":[]}').buffer
  assert.equal((await harness.respond({ data: encoded, config: { responseType: 'arraybuffer' }, headers: { 'content-type': 'application/problem+json' } })).code, 200)
})

function pageHarness() {
  const source = readFileSync(new URL('../src/modules/base/views/uc/index.vue', import.meta.url), 'utf8')
  const { descriptor } = parse(source)
  const state = { value: true, failRead: false, failSave: false, delayRead: false, delaySave: false, cancel: false, reads: 0, saves: [], messages: [] }
  const pendingReads = []
  const pendingSaves = []
  const watchers = []
  const sandbox = {
    exports: {},
    ref,
    reactive: value => value,
    computed: callback => ({ get value() { return callback() } }),
    watch: (source, callback) => watchers.push({ source, callback }),
    useUserStore: () => ({ getUserInfo: () => ({}) }),
    useTrans: () => ({ globalTrans: value => value, localTrans: value => value }),
    require(name) {
      if (name === '@/modules/base/api/permission') {
        return {
          async getLoginSettings() {
            state.reads++
            if (state.failRead) {
              throw new Error('Read failed')
            }
            if (state.delayRead) {
              const request = deferred()
              pendingReads.push(request)
              return request.promise
            }
            return { data: { allow_multi_device_login: state.value } }
          },
          async saveLoginSettings(data) {
            state.saves.push(data.allow_multi_device_login)
            if (state.failSave) {
              throw new Error('Save failed')
            }
            if (state.delaySave) {
              const request = deferred()
              pendingSaves.push(request)
              await request.promise
            }
            state.value = data.allow_multi_device_login
            return { data: { allow_multi_device_login: state.value } }
          },
        }
      }
      if (name === '@/hooks/useMessage.ts') {
        return { useMessage: () => ({
          async confirm() {
            if (state.cancel) {
              throw new Error('Cancelled')
            }
          },
          success: message => state.messages.push(message),
          error: message => state.messages.push(message),
        }) }
      }
      return {}
    },
  }
  const expose = '\nexports.page = { selected, loadLoginSettings, changeLoginSettings, allowMultiDeviceLogin, loginSettingsLoaded, loginSettingsLoading, loginSettingsSaving };'
  vm.runInNewContext(transpile(descriptor.scriptSetup.content + expose), sandbox)
  const page = sandbox.exports.page
  return {
    state,
    page,
    pendingReads,
    pendingSaves,
    selectTab(value) {
      page.selected.value = value
      watchers.find(watcher => watcher.source === page.selected).callback(value)
    },
  }
}

it('re-entering settings during a pending read keeps the switch disabled and avoids overlapping reads', async () => {
  const { state, page, pendingReads, selectTab } = pageHarness()
  state.delayRead = true
  selectTab('setting')
  await tick()
  selectTab('profile')
  selectTab('setting')
  await tick()
  assert.equal(state.reads, 1)
  assert.equal(page.loginSettingsLoading.value, true)
  assert.equal(page.loginSettingsLoaded.value, false)
  await page.changeLoginSettings()
  assert.equal(state.saves.length, 0)
  pendingReads[0].resolve({ data: { allow_multi_device_login: true } })
  await tick()
  assert.equal(page.loginSettingsLoading.value, false)
  assert.equal(page.allowMultiDeviceLogin.value, true)
  await page.changeLoginSettings()
  assert.equal(page.allowMultiDeviceLogin.value, false)
  assert.equal(state.value, false)
})

it('tab changes during a save cannot read and overwrite the saved setting', async () => {
  const { state, page, pendingSaves, selectTab } = pageHarness()
  await page.loadLoginSettings()
  state.delaySave = true
  const saving = page.changeLoginSettings()
  await tick()
  try {
    assert.equal(page.loginSettingsSaving.value, true)
    selectTab('profile')
    selectTab('setting')
    await tick()
    assert.equal(state.reads, 1)
  }
  finally {
    pendingSaves[0].resolve()
    await saving
  }
  assert.equal(page.allowMultiDeviceLogin.value, false)
  assert.equal(state.value, false)
  assert.equal(page.loginSettingsSaving.value, false)
})

it('page loads the server value, cancels closing and saves confirmed changes', async () => {
  const { state, page } = pageHarness()
  assert.equal(await page.changeLoginSettings(), false)
  assert.equal(state.saves.length, 0)
  await page.loadLoginSettings()
  assert.equal(page.allowMultiDeviceLogin.value, true)
  state.cancel = true
  await page.changeLoginSettings()
  assert.equal(page.allowMultiDeviceLogin.value, true)
  assert.equal(state.saves.length, 0)
  state.cancel = false
  await page.changeLoginSettings()
  assert.equal(page.allowMultiDeviceLogin.value, false)
  assert.deepEqual(state.saves, [false])
  await page.changeLoginSettings()
  assert.equal(page.allowMultiDeviceLogin.value, true)
  assert.equal(page.loginSettingsSaving.value, false)
})

it('failed page save reads the actual state and disables edits if it remains unknown', async () => {
  const { state, page } = pageHarness()
  await page.loadLoginSettings()
  state.failSave = true
  await page.changeLoginSettings()
  assert.equal(state.reads, 2)
  assert.equal(page.allowMultiDeviceLogin.value, true)
  state.failRead = true
  await page.changeLoginSettings()
  assert.equal(page.loginSettingsLoaded.value, false)
  assert.equal(page.loginSettingsSaving.value, false)
  const count = state.saves.length
  await page.changeLoginSettings()
  assert.equal(state.saves.length, count)
})
