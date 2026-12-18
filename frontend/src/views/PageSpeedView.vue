<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api, errorMessage } from '../api'

const route = useRoute()
const form = reactive({ url: '', strategy: 'mobile' })
const result = ref<any>(null)
const message = ref('')
const running = ref(false)

onMounted(async () => {
  try {
    const { data } = await api.get(`/sites/${route.params.id}`)
    form.url = data.data.url || ''
  } catch { /* 站点信息读取失败时保留手动输入 */ }
})

async function run() {
  message.value = ''
  running.value = true
  try {
    const { data } = await api.get(`/sites/${route.params.id}/pagespeed`, { params: { url: form.url, strategy: form.strategy } })
    result.value = data.data
  } catch (err) { message.value = errorMessage(err) }
  finally { running.value = false }
}
</script>

<template>
  <div>
    <h1 class="text-2xl font-semibold">PageSpeed</h1>
    <p class="mt-1 text-sm text-muted-foreground">调用 Google PageSpeed Insights 实时检测，分数与核心指标均来自真实检测。</p>
    <p v-if="message" class="mt-2 text-sm text-destructive">{{ message }}</p>

    <section class="mt-4 rounded-xl border border-border bg-card p-4">
      <form class="flex flex-wrap items-end gap-2" @submit.prevent="run">
        <label class="flex-1 text-sm">
          检测 URL
          <input v-model="form.url" class="mt-1 w-full rounded border border-input bg-card px-3 py-2" placeholder="https://example.com/page" required />
        </label>
        <label class="text-sm">
          设备
          <select v-model="form.strategy" class="mt-1 rounded border border-input bg-card px-3 py-2">
            <option value="mobile">移动端</option>
            <option value="desktop">桌面端</option>
          </select>
        </label>
        <button class="rounded bg-primary px-3 py-2 text-sm text-primary-foreground" :disabled="running">
          {{ running ? '检测中…' : '开始检测' }}
        </button>
      </form>
    </section>

    <section v-if="result" class="mt-4 rounded-xl border border-border bg-card p-4">
      <div class="grid grid-cols-2 gap-3 text-sm md:grid-cols-4">
        <div class="rounded border border-border p-3">性能 <div class="text-2xl font-semibold">{{ result.scores.performance ?? '-' }}</div></div>
        <div class="rounded border border-border p-3">可访问性 <div class="text-2xl font-semibold">{{ result.scores.accessibility ?? '-' }}</div></div>
        <div class="rounded border border-border p-3">最佳实践 <div class="text-2xl font-semibold">{{ result.scores.best_practices ?? '-' }}</div></div>
        <div class="rounded border border-border p-3">SEO <div class="text-2xl font-semibold">{{ result.scores.seo ?? '-' }}</div></div>
      </div>
      <h2 class="mt-4 font-medium">核心指标</h2>
      <ul class="mt-2 space-y-1 text-sm">
        <li>FCP：{{ result.vitals.first_contentful_paint || '-' }}</li>
        <li>LCP：{{ result.vitals.largest_contentful_paint || '-' }}</li>
        <li>TBT：{{ result.vitals.total_blocking_time || '-' }}</li>
        <li>CLS：{{ result.vitals.cumulative_layout_shift || '-' }}</li>
        <li>Speed Index：{{ result.vitals.speed_index || '-' }}</li>
      </ul>
      <p class="mt-3 text-xs text-muted-foreground">检测时间 {{ result.fetched_at }} · 设备 {{ result.strategy }}</p>
    </section>
  </div>
</template>
