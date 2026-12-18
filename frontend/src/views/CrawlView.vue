<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api, errorMessage } from '../api'
import { useSession } from '../stores/session'

const route = useRoute()
const session = useSession()
const jobs = ref<any[]>([])
const pages = ref<any[]>([])
const message = ref('')

async function load() {
  const id = route.params.id
  jobs.value = (await api.get(`/sites/${id}/crawl/jobs`)).data.data
  pages.value = (await api.get(`/sites/${id}/pages`)).data.data
}
onMounted(load)
async function start() {
  message.value = ''
  try {
    await api.post(`/sites/${route.params.id}/crawl/jobs`)
    message.value = '抓取已入队。搜索表现看板不会等它结束。'
    await load()
  } catch (err) { message.value = errorMessage(err) }
}
</script>

<template>
  <div>
    <h1 class="text-2xl font-semibold">页面扫描</h1>
    <p class="text-sm text-stone-600 mt-1">Python Worker 通过签名 Redis 队列回传结果，不会每抓一页就请求 Laravel。Playwright 只在需要渲染时尝试。</p>
    <button v-if="session.canOperate" class="mt-3 rounded bg-primary text-primary-foreground px-3 py-2 text-sm" @click="start">开始扫描</button>
    <p class="text-sm mt-2">{{ message }}</p>
    <div v-for="job in jobs" :key="job.id" class="mt-3 rounded border border-line bg-white p-3 text-sm">
      {{ job.status }} · {{ job.pages_fetched }} 页 · {{ job.is_fixture ? '内置夹具' : '外部 URL' }}
      <div class="mt-2 h-2 bg-stone-100 rounded"><div class="h-2 bg-moss rounded" :style="{ width: (job.progress || 0) + '%' }"></div></div>
    </div>
    <h2 class="mt-6 font-medium">页面索引 {{ pages.length }}</h2>
    <ul class="mt-2 text-sm space-y-1">
      <li v-for="page in pages" :key="page.id">{{ page.http_status }} · {{ page.title || '（无 Title）' }} · {{ page.url }}</li>
    </ul>
  </div>
</template>
