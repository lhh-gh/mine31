import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
// eslint-disable-next-line test/no-import-node-test -- Isolated lifecycle and authorization tests with Node.
import { it } from 'node:test'
import vm from 'node:vm'
import ts from 'typescript'

const tick = () => new Promise(resolve => setImmediate(resolve))
const png = () => ({ data: new Blob(['image'], { type: 'image/png' }) })

function harness(read) {
  const created = []
  const revoked = []
  const sandbox = { exports: {}, AbortController }
  const source = readFileSync(new URL('../src/utils/attachmentPreview.ts', import.meta.url), 'utf8')
  vm.runInNewContext(ts.transpileModule(source, { compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022 } }).outputText, sandbox)
  const cache = sandbox.exports.createAttachmentPreviewCache(read, () => {}, {
    createObjectURL() {
      const url = `blob:${created.length + 1}`
      created.push(url)
      return url
    },
    revokeObjectURL(url) { revoked.push(url) },
  })
  return { cache, created, revoked }
}

it('deduplicates previews, keeps stable references and releases objects on page and account changes', async () => {
  let calls = 0
  const { cache, created, revoked } = harness(async () => {
    calls++
    return png()
  })
  const resource = { id: 1, storage_mode: 'oss', url: 'https://example.com/private.png' }
  cache.sync([resource], true, 'user-1')
  cache.sync([resource], true, 'user-1')
  await tick()
  assert.equal(calls, 1)
  assert.equal(cache.get(resource), 'blob:1')
  assert.equal(resource.url, 'https://example.com/private.png')
  cache.sync([resource], true, 'user-2')
  await tick()
  assert.equal(calls, 2)
  assert.deepEqual(revoked, ['blob:1'])
  cache.sync([], true, 'user-2')
  assert.deepEqual(revoked, created)
})

it('denies cloud reads without permission and never falls back to the anonymous cloud URL', async () => {
  let calls = 0
  const { cache } = harness(async () => {
    calls++
    throw Object.assign(new Error('Reference not found'), { code: 404 })
  })
  const cloud = { id: 7, storage_mode: 'oss', url: 'https://example.com/private.png' }
  const publicUrl = 'https://public.example.com/old.png'
  cache.sync([cloud, publicUrl], false, 'user-1')
  await tick()
  assert.equal(calls, 0)
  assert.equal(cache.get(cloud), undefined)
  cache.sync([cloud, publicUrl], true, 'user-1')
  await tick()
  assert.equal(calls, 2)
  assert.equal(cache.get(cloud), undefined)
  assert.equal(cache.get(publicUrl), publicUrl)
  cache.clear()
})

it('caps network concurrency and cancels queued or stale page requests before creating Blob URLs', async () => {
  const pending = []
  const signals = []
  const { cache, created } = harness((target, signal) => new Promise((resolve) => {
    pending.push(resolve)
    signals.push(signal)
  }))
  const resources = Array.from({ length: 12 }, (_, index) => ({ id: index + 1, storage_mode: 'qiniu' }))
  cache.sync(resources, true, 'user-1')
  await tick()
  assert.equal(pending.length, 4)
  cache.sync([], true, 'user-1')
  assert.equal(signals.every(signal => signal.aborted), true)
  pending.forEach(resolve => resolve(png()))
  await tick()
  assert.equal(pending.length, 4)
  assert.deepEqual(created, [])
})

it('clears loaded private images immediately when read permission or login is removed', async () => {
  const { cache, revoked } = harness(async () => png())
  const cloud = { id: 2, storage_mode: 'cos' }
  cache.sync([cloud], true, 'user-1')
  await tick()
  cache.sync([cloud], false, 'user-1')
  assert.equal(cache.get(cloud), undefined)
  assert.deepEqual(revoked, ['blob:1'])
})
