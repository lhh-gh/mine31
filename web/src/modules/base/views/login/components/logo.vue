<!--
 - MineAdmin is committed to providing solutions for quickly building web applications
 - Please view the LICENSE file that was distributed with this source code,
 - For the full copyright and license information.
 - Thank you very much for using MineAdmin.
 -
 - @Author X.Mo<root@imoi.cn>
 - @Link   https://github.com/mineadmin
-->
<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import LogoSvg from '@/assets/images/logo.svg'
import useSiteStore from '@/store/modules/useSiteStore'

const { t } = useI18n()

const siteStore = useSiteStore()
const appTitle = computed(() => siteStore.name)
</script>

<template>
  <div class="relative w-auto flex items-center gap-x-3">
    <img :alt="appTitle" :src="siteStore.site.site_logo || LogoSvg" class="login-logo">
    <h3 class="text-4xl text-white tracking-[3px] lg:text-[#2d2d33ff]">
      {{ appTitle }}
    </h3>
    <div class="pure-tag">
      {{ t('mineAdmin.mark') }}
    </div>
  </div>
</template>
