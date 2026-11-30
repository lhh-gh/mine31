/**
 * MineAdmin is committed to providing solutions for quickly building web applications
 * Please view the LICENSE file that was distributed with this source code,
 * For the full copyright and license information.
 * Thank you very much for using MineAdmin.
 *
 * @Author X.Mo<root@imoi.cn>
 * @Link   https://github.com/mineadmin
 */
import useUploadPolicyStore from '@/store/modules/useUploadPolicyStore'

export async function uploadLocal(options: any, url?: string, key?: string) {
  if (!url || url === '/admin/attachment/upload') {
    const store = useUploadPolicyStore()
    await store.refresh(true)
    const policy = store.policy!
    const suffix = String(options.file.name).split('.').pop()!.toLowerCase()
    const image = ['jpg', 'jpeg', 'png', 'gif', 'webp'].includes(suffix)
    const allowed = policy[image ? 'upload_allow_image' : 'upload_allow_file']
    const maximum = policy[image ? 'upload_image_max_size' : 'upload_file_max_size'] * 1048576
    if (!allowed.includes(suffix) || options.file.size < 1 || options.file.size > maximum) {
      throw new Error(String(useTrans('baseSystemConfig.uploadRejected')))
    }
  }
  const upload = (formData: FormData) => {
    return useHttp().post(url ?? '/admin/attachment/upload', formData)
  }

  return new Promise((resolve, reject) => {
    const formData = new FormData()
    formData.append(key ?? 'file', options.file)
    upload(formData).then((res: Record<string, any>) => {
      res.code === 200 ? resolve(res) : reject(res)
    }).catch((err) => {
      reject(err)
    })
  })
}
