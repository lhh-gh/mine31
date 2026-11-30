import type { PageList, ResponseStruct } from '#/global'
import type { StorageMode } from './attachment'

export interface ConfigGroup {
  id: number
  code: string
  name: string
  sort: number
  remark: string
  is_builtin: boolean
  revision: number
}
export interface ConfigItem {
  id: number
  group_id: number
  key: string
  name: string
  input_type: string
  value_type: string
  value?: unknown
  options: { label: string, value: string }[]
  sort: number
  remark: string
  is_builtin: boolean
  is_sensitive: boolean
  is_set: boolean
  is_internal: boolean
  revision: number
}
export interface GroupForm { group: ConfigGroup, items: ConfigItem[] }
export interface StorageTestError {
  message?: string
  detail?: string
  error_code?: string
  http_status?: number
  request_id?: string
}
export interface StorageConfig {
  fields: Record<string, string>
  secrets: Record<string, boolean>
  revision: number
  is_set: boolean
  locked: boolean
  root?: string
  error?: string | null
  test?: StorageTestError & { status: string, storage: boolean, public: boolean | null, cleanup: boolean, expired?: boolean, step: string, pending_cleanup?: string, pending_marker_cleanup?: string, cleanup_error?: StorageTestError, public_error?: StorageTestError }
}
export interface StorageState {
  driver: StorageMode
  group_revision: number
  encryption_available: boolean
  configs: Record<StorageMode, StorageConfig>
}
export function groups(): Promise<ResponseStruct<ConfigGroup[]>> {
  return useHttp().get('/admin/system/config-groups')
}
export function groupForm(code: string): Promise<ResponseStruct<GroupForm>> {
  return useHttp().get(`/admin/system/config-groups/${code}/form`)
}
export function saveValues(code: string, revision: number, values: Record<string, unknown>): Promise<ResponseStruct<GroupForm>> {
  return useHttp().put(`/admin/system/config-groups/${code}/values`, { expected_revision: revision, values })
}
export function createGroup(data: Record<string, unknown>): Promise<ResponseStruct<ConfigGroup>> {
  return useHttp().post('/admin/system/config-groups', data)
}
export function updateGroup(id: number, data: Record<string, unknown>): Promise<ResponseStruct<ConfigGroup>> {
  return useHttp().put(`/admin/system/config-groups/${id}`, data)
}
export function deleteGroup(id: number, revision: number) {
  return useHttp().delete(`/admin/system/config-groups/${id}`, { data: { expected_revision: revision } })
}
export function items(groupId: number, page: number, size = 20): Promise<ResponseStruct<PageList<ConfigItem>>> {
  return useHttp().get('/admin/system/configs', { params: { group_id: groupId, page, page_size: size } })
}
export function createItem(data: Record<string, unknown>) {
  return useHttp().post('/admin/system/configs', data)
}
export function updateItem(id: number, data: Record<string, unknown>) {
  return useHttp().put(`/admin/system/configs/${id}`, data)
}
export function deleteItem(id: number, revision: number) {
  return useHttp().delete(`/admin/system/configs/${id}`, { data: { expected_revision: revision } })
}
export function storage(): Promise<ResponseStruct<StorageState>> {
  return useHttp().get('/admin/system/storage')
}
export function saveStorage(driver: StorageMode, revision: number, fields: Record<string, string>): Promise<ResponseStruct<StorageState>> {
  return useHttp().put(`/admin/system/storage/${driver}`, { expected_revision: revision, fields }, { timeout: 120000 })
}
export function testStorage(driver: StorageMode, revision: number): Promise<ResponseStruct<StorageState>> {
  return useHttp().post(`/admin/system/storage/${driver}/test`, { expected_revision: revision }, { timeout: 120000 })
}
export function switchStorage(driver: StorageMode, revision: number, groupRevision: number): Promise<ResponseStruct<StorageState>> {
  return useHttp().put('/admin/system/storage/default', { driver, expected_revision: revision, expected_group_revision: groupRevision })
}
