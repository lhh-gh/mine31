import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
// eslint-disable-next-line test/no-import-node-test -- Exercise the actual upload component with isolated Vue state.
import { it } from 'node:test'
import vm from 'node:vm'
import ts from 'typescript'
import * as vue from 'vue'
import { compileScript, parse } from 'vue/compiler-sfc'

function harness(t, multiple = true) {
  const source = readFileSync(new URL('../src/components/ma-upload-image/index.vue', import.meta.url), 'utf8')
  const { descriptor } = parse(source)
  const script = compileScript(descriptor, { id: 'upload-image-test' })
  const props = vue.reactive({ modelValue: null, multiple })
  const emitted = []
  const modules = {
    'vue': vue,
    'radash': { isArray: Array.isArray, uid: () => 'isolated' },
    '@/hooks/useMessage.ts': { useMessage: () => ({}) },
    '@/utils/uploadLocal.ts': { uploadLocal: () => {} },
    '@/hooks/useAttachmentPreview': { useAttachmentPreview: () => () => undefined },
    '@/hooks/useImageViewer': { useImageViewer: () => {} },
  }
  const sandbox = {
    exports: {},
    require: name => modules[name] ?? {},
    ref: vue.ref,
    computed: vue.computed,
    watch: vue.watch,
    useTrans: () => ({ localTrans: key => key }),
    document: { querySelector: () => null },
  }
  vm.runInNewContext(ts.transpileModule(script.content, { fileName: 'upload-image.tsx', compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022, jsx: ts.JsxEmit.React } }).outputText, sandbox)
  const scope = vue.effectScope()
  t.after(() => scope.stop())
  const component = scope.run(() => sandbox.exports.default.setup(props, {
    expose() {},
    emit(event, value) {
      assert.equal(event, 'update:modelValue')
      emitted.push(value)
      // Simulate the parent echoing v-model back on Vue's next update.
      props.modelValue = value
    },
  }))
  return { component, props, emitted }
}

it('keeps pending uploads through parent v-model updates and matches deduplicated results by upload uid', async (t) => {
  const { component, emitted } = harness(t)
  const response = { code: 200, data: { id: 7, origin_name: 'private.png', url: 'https://example.com/private.png' } }
  component.fileList.value = [
    { uid: 1, name: 'first.png', url: 'blob:first', status: 'uploading' },
    { uid: 2, name: 'second.png', url: 'blob:second', status: 'uploading' },
  ]
  component.fileList.value[0].response = response
  component.handleSuccess(response, component.fileList.value[0])
  await vue.nextTick()
  assert.deepEqual(Array.from(emitted[0]), [response.data.url])
  assert.deepEqual(Array.from(component.fileList.value, file => file.uid), [1, 2])
  assert.equal(component.fileList.value[1].url, 'blob:second')

  // Both files may reuse the same server attachment after hash deduplication.
  component.fileList.value[1].response = response
  component.handleSuccess(response, component.fileList.value[1])
  await vue.nextTick()
  assert.deepEqual(Array.from(emitted[1]), [response.data.url, response.data.url])
  assert.deepEqual(Array.from(component.fileList.value, file => file.url), [response.data.url, response.data.url])
  assert.equal(emitted.flat().some(url => url.startsWith('blob:')), false)
})

it('ignores an upload completion after the form replaces or removes its file', async (t) => {
  const { component, props, emitted } = harness(t, false)
  const response = { code: 200, data: { id: 8, origin_name: 'late.png', url: 'https://example.com/late.png' } }
  const pending = { uid: 3, name: 'late.png', url: 'blob:pending', status: 'uploading', response }
  component.fileList.value = [pending]
  props.modelValue = 'https://example.com/saved.png'
  await vue.nextTick()
  assert.doesNotThrow(() => component.handleSuccess(response, pending))
  assert.equal(emitted.length, 0)
  assert.equal(component.fileList.value[0].url, props.modelValue)

  props.modelValue = ''
  await vue.nextTick()
  assert.doesNotThrow(() => component.handleSuccess(response, pending))
  assert.equal(emitted.length, 0)
  assert.equal(component.fileList.value.length, 0)
})
