<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api } from '../api'

const route = useRoute()
const data = ref<any>(null)
const labels: Record<string, string> = {
  trigger: '触发',
  input_snapshot: '输入快照',
  strategy_memory: '策略记忆',
  agent: 'Agent / Prompt',
  routing: '模型路由',
  budget_reserve: '预算预留',
  model_call: '模型调用',
  validation: '输出校验',
  task: '业务任务',
  result: '结果',
}
onMounted(async () => {
  data.value = (await api.get(`/sites/${route.params.id}/ai/traces/${route.params.traceId}`)).data.data
})
</script>

<template>
  <div v-if="data">
    <h1 class="text-2xl font-semibold">AI 执行链</h1>
    <p class="text-sm text-stone-600">{{ data.trace.agent_role }} · {{ data.trace.priority }} · {{ data.trace.status }} · {{ data.trace.is_demo ? '演示模型' : '外部模型' }}</p>
    <ol class="mt-4 space-y-3">
      <li v-for="step in data.steps" :key="step.id" class="rounded border border-line bg-white p-3">
        <div class="text-xs text-moss">{{ step.seq }}. {{ labels[step.step_type] || step.step_type }}</div>
        <pre class="text-xs overflow-auto whitespace-pre-wrap">{{ step.payload }}</pre>
      </li>
    </ol>
  </div>
</template>
