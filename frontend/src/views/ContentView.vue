<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api, errorMessage } from '../api'
import { useSession } from '../stores/session'

const route = useRoute()
const session = useSession()
const drafts = ref<any[]>([])
const keyword = ref('露营灯')
const message = ref('')

async function load() {
  drafts.value = (await api.get(`/sites/${route.params.id}/content/drafts`)).data.data
}
onMounted(load)
async function generate() {
  message.value = ''
  try {
    await api.post(`/sites/${route.params.id}/content/generate`, { keyword: keyword.value })
    await load()
  } catch (err) { message.value = errorMessage(err) }
}
async function review(id: number) {
  try {
    await api.post(`/sites/${route.params.id}/content/${id}/review`)
    await load()
  } catch (err) { message.value = errorMessage(err) }
}
async function confirm(id: number) {
  const { data } = await api.post(`/sites/${route.params.id}/content/${id}/approve`)
  message.value = data.data.message
  await load()
}
async function publish(id: number) {
  message.value = ''
  try {
    const { data } = await api.post(`/sites/${route.params.id}/content/${id}/publish`)
    const url = data.data?.publish?.external_url
    message.value = (data.data?.message || '已发布') + (url ? `：${url}` : '')
    await load()
  } catch (err) { message.value = errorMessage(err) }
}
</script>

<template>
  <div>
    <h1 class="text-2xl font-semibold">内容草稿</h1>
    <p class="text-sm rounded bg-accent border border-border text-warning p-3 mt-2">规则先查覆盖、重复和自相残。审核使用独立 Reviewer，不能只靠撰写模型给自己打分。自动检查不保证内容属实。发布前需人工确认；若已在 WordPress 自动化中开启自动发布，确认后会直接写入站点。</p>
    <form v-if="session.canOperate" class="mt-3 flex gap-2" @submit.prevent="generate">
      <input v-model="keyword" class="rounded border border-line px-3 py-2" />
      <button class="rounded bg-primary text-primary-foreground px-3">生成草稿（P3）</button>
    </form>
    <p class="text-sm mt-2">{{ message }}</p>
    <article v-for="draft in drafts" :key="draft.id" class="mt-4 rounded border border-line bg-white p-4 text-sm">
      <div class="font-medium">{{ draft.title }} · {{ draft.publication_status }}</div>
      <a v-if="draft.external_url" class="text-sm text-primary underline" :href="draft.external_url" target="_blank" rel="noopener">{{ draft.external_url }}</a>
      <p class="mt-2 whitespace-pre-wrap">{{ draft.body }}</p>
      <div v-for="review in draft.reviews" :key="review.id" class="mt-3 bg-stone-50 p-3 rounded">
        <div>审核 {{ review.verdict }} · 撰写模型 {{ review.writer_model_id }} · 审核模型 {{ review.reviewer_model_id ?? '无独立模型' }}</div>
        <div>{{ review.disclaimer }}</div>
        <div>规则：{{ review.rule_findings }}</div>
      </div>
      <div class="mt-2 flex gap-3" v-if="session.canOperate">
        <button @click="review(draft.id)">规则 + 独立审核</button>
        <button v-if="session.canApprove" @click="confirm(draft.id)">人工确认</button>
        <button @click="publish(draft.id)">尝试发布</button>
      </div>
    </article>
  </div>
</template>
