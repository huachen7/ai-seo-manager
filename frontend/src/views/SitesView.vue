<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, errorMessage } from '../api'
import { useSession } from '../stores/session'

const session = useSession()
const router = useRouter()
const form = ref({ name: '', url: '', execution_mode: 'suggest' })
const error = ref('')

async function createSite() {
  error.value = ''
  try {
    const { data } = await api.post('/sites', form.value)
    await session.load()
    session.choose(data.data.id)
    router.push('/sites/' + data.data.id)
  } catch (err) {
    error.value = errorMessage(err)
  }
}
</script>

<template>
  <div>
    <h1 class="text-2xl font-semibold">网站</h1>
    <p class="text-sm text-muted-foreground mt-1">新站默认「建议」或「审核后执行」。自动写回与发布在站点「WordPress 自动化」中配置。</p>
    <div class="mt-4 grid gap-3">
      <button v-for="site in session.sites" :key="site.id" class="text-left rounded-xl border border-line bg-white p-4" @click="session.choose(site.id); router.push('/sites/' + site.id)">
        <div class="font-medium">{{ site.name }}</div>
        <div class="text-sm text-stone-600">GSC {{ site.gsc_status }} · 角色 {{ site.role }}</div>
      </button>
    </div>
    <form v-if="session.canOperate" class="mt-6 rounded-xl border border-line bg-white p-4 grid gap-3" @submit.prevent="createSite">
      <h2 class="font-medium">添加网站</h2>
      <input v-model="form.name" placeholder="名称" class="rounded border border-line px-3 py-2" required />
      <input v-model="form.url" placeholder="https://" class="rounded border border-line px-3 py-2" required />
      <select v-model="form.execution_mode" class="rounded border border-line px-3 py-2">
        <option value="suggest">建议</option>
        <option value="review">审核后执行</option>
      </select>
      <p v-if="error" class="text-sm text-destructive">{{ error }}</p>
      <button class="rounded bg-primary text-primary-foreground py-2">添加</button>
      <p class="text-xs text-stone-500">添加公网 URL 后需要完成 GSC 授权或 DNS/HTML 验证。私网地址会被拒绝。</p>
    </form>
  </div>
</template>
