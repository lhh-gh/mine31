<!--
 - MineAdmin is committed to providing solutions for quickly building web applications
 - Please view the LICENSE file that was distributed with this source code,
 - For the full copyright and license information.
 - Thank you very much for using MineAdmin.
 -
 - @Author X.Mo<root@imoi.cn>
 - @Link   https://github.com/mineadmin
-->
<i18n lang="yaml">
en:
  profile: Profile
  setting: Account setting
  changeAvatar: Change avatar
  removeAvatar: Remove avatar
  changeProfileOrPassword: Modify profile or password
  explain: Explain
  action: Action
  whetherReceiveMsg: Whether receive message
  whetherMultiDeviceLogin: Allow multi-device login
  multiDeviceEnabled: Allow this account to stay signed in on multiple devices or browsers.
  multiDeviceDisabled: Only one sign-in is allowed. Signing in elsewhere will sign you out here.
  multiDeviceConfirm: Turning this off keeps this sign-in and immediately revokes all other sign-ins. Continue?
  multiDeviceSaved: Login settings saved.
  multiDeviceClosed: Multi-device login disabled. Other sign-ins have been revoked.
  loginSettingsUnavailable: Unable to confirm login settings. Please retry.
  retry: Retry
  userinfo:
    nickname: Nick name
    username: Account
    avatar: Avatar
    signed: Signed
    email: Email
    phone: Phone
    loginIp: Login ip
    loginTime: Login Datetime
zh_CN:
  profile: 个人资料
  setting: 账号设置
  changeAvatar: 修改头像
  removeAvatar: 移除头像
  changeProfileOrPassword: 修改个人信息或密码
  explain: 说明
  action: 动作
  whetherReceiveMsg: 是否接收消息
  whetherMultiDeviceLogin: 允许多设备登录
  multiDeviceEnabled: 允许同一账号在多个设备或浏览器同时登录。
  multiDeviceDisabled: 仅保留一个登录；在其他地方登录会使当前登录失效。
  multiDeviceConfirm: 关闭后将保留本次登录，其他设备或浏览器的登录将立即失效。是否继续？
  multiDeviceSaved: 登录设置已保存。
  multiDeviceClosed: 已关闭多设备登录，其他登录已失效。
  loginSettingsUnavailable: 无法确认登录设置，请重试。
  retry: 重试
  userinfo:
    nickname: 昵称
    username: 账号
    avatar: 头像
    signed: 个人签名
    email: 邮箱
    phone: 手机
    loginIp: 登录IP
    loginTime: 登录时间
zh_TW:
  profile: 個人資料
  setting: 賬號設置
  changeAvatar: 修改頭像
  removeAvatar: 移除頭像
  changeProfileOrPassword: 修改個人資料或密碼
  explain: 説明
  action: 動作
  whetherReceiveMsg: 是否接受消息
  whetherMultiDeviceLogin: 允許多設備登錄
  multiDeviceEnabled: 允許同一賬號在多個設備或瀏覽器同時登錄。
  multiDeviceDisabled: 僅保留一個登錄；在其他地方登錄會使當前登錄失效。
  multiDeviceConfirm: 關閉後將保留本次登錄，其他設備或瀏覽器的登錄將立即失效。是否繼續？
  multiDeviceSaved: 登錄設置已保存。
  multiDeviceClosed: 已關閉多設備登錄，其他登錄已失效。
  loginSettingsUnavailable: 無法確認登錄設置，請重試。
  retry: 重試
  userinfo:
    nickname: 昵稱
    username: 賬號
    avatar: 頭像
    signed: 個人簽名
    email: 郵箱
    phone: 手機
    loginIp: 登錄IP
    loginTime: 登錄時間
</i18n>

<script setup lang="ts">
import UcContainer from './components/container.vue'
import UcModifyInfo from './components/modify-info.vue'
import UcTitle from './components/title.vue'
import { useMessage } from '@/hooks/useMessage.ts'
import { getLoginSettings, saveLoginSettings } from '@/modules/base/api/permission'

const modalRef = ref()
const selected = ref('profile')
const userStore = useUserStore()
const { globalTrans, localTrans: t } = useTrans()
const tabOptions = reactive([
  { label: t('profile'), value: 'profile' },
  { label: t('setting'), value: 'setting' },
])

const msg = useMessage()
const allowMultiDeviceLogin = ref(false)
const loginSettingsLoaded = ref(false)
const loginSettingsLoading = ref(false)
const loginSettingsSaving = ref(false)

async function loadLoginSettings() {
  if (loginSettingsLoading.value || loginSettingsSaving.value) {
    return
  }
  loginSettingsLoading.value = true
  loginSettingsLoaded.value = false
  try {
    const { data } = await getLoginSettings()
    allowMultiDeviceLogin.value = data.allow_multi_device_login
    loginSettingsLoaded.value = true
  }
  catch {
    msg.error(t('loginSettingsUnavailable'))
  }
  finally {
    loginSettingsLoading.value = false
  }
}

async function changeLoginSettings(): Promise<boolean> {
  if (!loginSettingsLoaded.value || loginSettingsLoading.value || loginSettingsSaving.value) {
    return false
  }
  const allow = !allowMultiDeviceLogin.value
  let reloadSettings = false
  loginSettingsSaving.value = true
  try {
    if (!allow) {
      try {
        await msg.confirm(t('multiDeviceConfirm'))
      }
      catch {
        return false
      }
    }
    try {
      const { data } = await saveLoginSettings({ allow_multi_device_login: allow })
      allowMultiDeviceLogin.value = data.allow_multi_device_login
      msg.success(t(data.allow_multi_device_login ? 'multiDeviceSaved' : 'multiDeviceClosed'))
    }
    catch {
      reloadSettings = true
    }
  }
  finally {
    loginSettingsSaving.value = false
  }
  if (reloadSettings) {
    await loadLoginSettings()
  }
  // 开关值以服务端响应为准，不在保存完成后再次自动翻转。
  return false
}

watch(selected, (value) => {
  if (value === 'setting') {
    loadLoginSettings()
  }
})

const displayUserInfo = computed(() => userStore.getUserInfo() ?? {})
const avatar = ref<string>(userStore.getUserInfo()?.avatar ?? '')

const showFields = reactive({
  nickname: t('userinfo.nickname'),
  username: t('userinfo.username'),
  signed: t('userinfo.signed'),
  email: t('userinfo.email'),
  phone: t('userinfo.phone'),
  login_ip: t('userinfo.loginIp'),
  login_time: t('userinfo.loginTime'),
})

watch(avatar, async (val: string | undefined) => {
  const response: any = await useHttp().post('/admin/permission/update', { avatar: val ?? '' })
  if (response.code === 200) {
    msg.success(globalTrans('crud.updateSuccess'))
    const userInfo = userStore.getUserInfo()
    if (userInfo) {
      userInfo.avatar = val ?? ''
    }
  }
})
</script>

<template>
  <UcContainer>
    <UcTitle>
      <template #extra>
        <m-button class="h-8" @click="() => modalRef.openModal() ">
          {{ t('changeProfileOrPassword') }}
        </m-button>
      </template>
    </UcTitle>
    <div class="mine-uc-layout-content">
      <div class="w-full">
        <m-tabs
          v-model="selected"
          class="text-sm lg:w-6/12"
          :options="tabOptions"
        />
        <ul v-if="selected === 'profile'" class="info-list">
          <li class="!b-none">
            <div class="desc-item">
              <div class="desc-label">
                {{ t('userinfo.avatar') }}
              </div>
              <div class="desc-value">
                <ma-upload-image v-model="avatar" />
              </div>
            </div>
          </li>
          <template v-for="(value, key) in displayUserInfo">
            <li v-if="showFields[key]">
              <div class="desc-item">
                <div class="desc-label">
                  {{ showFields[key] }}
                </div>
                <div class="desc-value">
                  {{ value ?? '-' }}
                </div>
              </div>
            </li>
          </template>
        </ul>

        <ul v-if="selected === 'setting'" class="info-list b-1 b-gray-2 rounded b-solid dark-b-dark-4">
          <li class="bg-gray-1 !b-none dark-bg-dark-5">
            <div class="desc-item">
              <div class="desc-label font-bold">
                {{ t('explain') }}
              </div>
              <div class="desc-value font-bold">
                {{ t('action') }}
              </div>
            </div>
          </li>
          <li>
            <div class="desc-item">
              <div class="desc-label">
                {{ t('whetherReceiveMsg') }}
              </div>
              <div class="desc-value">
                <!--                <m-switch v-model="form.isReceiveMsg" /> -->
              </div>
            </div>
          </li>
          <li>
            <div class="desc-item">
              <div class="desc-label">
                {{ t('whetherMultiDeviceLogin') }}
              </div>
              <div class="desc-value">
                <el-switch
                  :model-value="allowMultiDeviceLogin"
                  :aria-label="t('whetherMultiDeviceLogin')"
                  :loading="loginSettingsLoading || loginSettingsSaving"
                  :disabled="!loginSettingsLoaded || loginSettingsLoading || loginSettingsSaving"
                  :before-change="changeLoginSettings"
                />
                <m-button v-if="!loginSettingsLoaded && !loginSettingsLoading" class="ml-3" @click="loadLoginSettings">
                  {{ t('retry') }}
                </m-button>
              </div>
            </div>
            <p v-if="loginSettingsLoaded" class="px-3 pt-2 text-xs text-gray-5">
              {{ t(allowMultiDeviceLogin ? 'multiDeviceEnabled' : 'multiDeviceDisabled') }}
            </p>
          </li>
        </ul>
      </div>
    </div>

    <UcModifyInfo ref="modalRef" />
  </UcContainer>
</template>

<style scoped lang="scss">
.info-list {
  @apply w-full mt-3;

  & li {
    @apply b-t-1 b-t-gray-2 b-t-solid pr-2.5 dark-b-t-dark-4 py-4 text-sm hover-bg-gray-50 dark-hover-bg-dark-5;

    .desc-item {
      @apply w-full lg:w-6/12 flex items-center justify-between text-stone-8 dark-text-stone-3;

      .desc-label {
        @apply w-6/12 lg:w-5/12 pl-2 lg:pl-3 truncate;
      }

      .desc-value {
        @apply w-6/12 lg:w-7/12 text-left truncate;
      }
    }
  }
}
</style>
