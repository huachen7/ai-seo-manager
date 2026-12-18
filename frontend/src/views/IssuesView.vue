<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api } from '../api'
import { useSession } from '../stores/session'

const route = useRoute()
const session = useSession()
const issues = ref<any[]>([])
const report = ref<any>(null)
const severity = ref('')

async function load() {
  const id = route.params.id
  report.value = (await api.get(`/sites/${id}/seo/report`)).data.data
  issues.value = (await api.get(`/sites/${id}/seo/issues`, { params: { severity: severity.value || undefined } })).data.data
}
onMounted(load)
async function audit() {
  await api.post(`/sites/${route.params.id}/seo/audit`)
  await load()
}
async function task(issue: any) {
  await api.post(`/sites/${route.params.id}/tasks`, { type: issue.suggested_action_type, target_url: issue.url, issue_code: issue.code, title: issue.code })
}
</script>

<template>
  <div>
    <h1 class="text-2xl font-semibold">技术 SEO</h1>
    <p class="text-sm text-stone-600">这些问题由规则引擎判定，不调用模型。性能模块未接入 PageSpeed，不显示假分数。</p>
    <div class="mt-3 text-sm">健康分 {{ report?.score ?? '—' }}</div>
    <pre class="text-xs bg-white border border-line rounded p-3 overflow-auto">{{ report?.module_scores }}</pre>
    <div class="mt-3 flex gap-2">
      <select v-model="severity" class="rounded border border-line px-2 py-1" @change="load">
        <option value="">全部级别</option>
        <option>critical</option><option>high</option><option>medium</option><option>low</option>
      </select>
      <button v-if="session.canOperate" class="rounded bg-primary text-primary-foreground px-3 py-1 text-sm" @click="audit">重新检测</button>
    </div>
    <ul class="mt-4 space-y-2">
      <li v-for="issue in issues" :key="issue.id" class="rounded border border-line bg-white p-3 text-sm">
        <div class="font-medium">{{ issue.code }} · {{ issue.severity }}</div>
        <div class="text-stone-600">{{ issue.url }}</div>
        <div>{{ issue.evidence }}</div>
        <button v-if="session.canOperate" class="mt-1 underline" @click="task(issue)">生成建议任务</button>
      </li>
    </ul>
  </div>
</template>
