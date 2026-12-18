<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api, errorMessage } from '../api'
import { useSession } from '../stores/session'

const route = useRoute()
const session = useSession()
const config = ref<any>({})
const form = reactive({ api_key: '', cx: '' })
const keyword = ref('')
const items = ref<any[]>([])
const message = ref('')

async function load() {
  const { data } = await api.get(`/sites/${route.params.id}/serp`)
  config.value = data.data
  form.cx = data.data.cx || ''
}
onMounted(load)

async function save() {
  message.value = ''
  try {
    const { data } = await api.put(`/sites/${route.params.id}/serp`, { api_key: form.api_key, cx: form.cx })
    config.value = data.data
    form.api_key = ''
    message.value = '已保存 SERP 配置。'
  } catch (err) { message.value = errorMessage(err) }
}
async function query() {
  message.value = ''
  try {
    const { data } = await api.post(`/sites/${route.params.id}/serp/query`, { q: keyword.value })
    items.value = data.data.items || []
  } catch (err) { message.value = errorMessage(err) }
}
</script>

<template>
  <div>
    <h1 class="text-2xl font-semibold">SERP 查询</h1>
    <p class="mt-1 text-sm text-muted-foreground">{{ config.note }}</p>
    <p v-if="message" class="mt-2 text-sm text-destructive">{{ message }}</p>

    <section class="mt-4 rounded-xl border border-border bg-card p-4">
      <h2 class="font-medium">Google Custom Search 配置</h2>
      <div class="mt-2 text-sm">状态：{{ config.configured ? '已配置' : '未配置' }} · Key {{ config.has_key ? '已保存' : '未保存' }}</div>
      <form class="mt-3 grid gap-2 md:grid-cols-2" @submit.prevent="save">
        <input v-model="form.api_key" type="password" class="rounded border border-input bg-card px-3 py-2 text-sm" :placeholder="config.has_key ? 'API Key 已保存，留空不修改' : 'Google API Key'" />
        <input v-model="form.cx" class="rounded border border-input bg-card px-3 py-2 text-sm" placeholder="搜索引擎 CX" />
        <button v-if="session.canApprove" class="rounded bg-primary px-3 py-2 text-sm text-primary-foreground md:col-span-2">保存配置</button>
      </form>
    </section>

    <section class="mt-4 rounded-xl border border-border bg-card p-4">
      <h2 class="font-medium">实时查询</h2>
      <form class="mt-2 flex flex-wrap gap-2" @submit.prevent="query">
        <input v-model="keyword" class="min-w-[240px] flex-1 rounded border border-input bg-card px-3 py-2 text-sm" placeholder="输入关键词" required />
        <button class="rounded border border-border px-3 py-2 text-sm">查询</button>
      </form>
      <ol class="mt-3 space-y-3 text-sm">
        <li v-for="(item, index) in items" :key="index" class="rounded border border-border p-3">
          <a class="font-medium text-primary underline" :href="item.link" target="_blank" rel="noopener">{{ item.title }}</a>
          <p class="mt-1 text-muted-foreground">{{ item.snippet }}</p>
          <p class="mt-1 break-all text-xs text-muted-foreground">{{ item.link }}</p>
        </li>
      </ol>
      <p v-if="!items.length" class="mt-3 text-sm text-muted-foreground">还没有查询结果。</p>
    </section>

    <section v-if="config.keywords?.length" class="mt-4 rounded-xl border border-border bg-card p-4">
      <h2 class="font-medium">监控词</h2>
      <ul class="mt-2 space-y-1 text-sm">
        <li v-for="item in config.keywords" :key="item.keyword">{{ item.keyword }} · {{ item.country }} · {{ item.device }}</li>
      </ul>
    </section>
  </div>
</template>
