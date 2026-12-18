<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { api, errorMessage } from '../api'
import { useSession } from '../stores/session'

const route = useRoute()
const session = useSession()
const tasks = ref<any[]>([])
const message = ref('')

async function load() {
  tasks.value = (await api.get(`/sites/${route.params.id}/tasks`)).data.data
}
onMounted(load)
async function act(id: number, action: string) {
  message.value = ''
  try {
    const { data } = await api.post(`/tasks/${id}/${action}`)
    message.value = data.data.result_message || data.data.status
    await load()
  } catch (err) { message.value = errorMessage(err) }
}
</script>

<template>
  <div>
    <h1 class="text-2xl font-semibold">任务</h1>
    <p class="text-sm text-stone-600">高风险动作默认需要审核。批准并执行后会写回 WordPress（若已配置集成）；低风险标题/摘要可按配置自动应用，并支持回滚。</p>
    <p class="text-sm mt-2">{{ message }}</p>
    <article v-for="task in tasks" :key="task.id" class="mt-3 rounded border border-line bg-white p-3 text-sm">
      <div class="font-medium">{{ task.title }}</div>
      <div>{{ task.status }} · 风险 {{ task.risk_level }} · {{ task.type }}</div>
      <div class="mt-2 flex gap-3">
        <button v-if="session.canApprove && ['suggested','pending_approval'].includes(task.status)" @click="act(task.id,'approve')">批准</button>
        <button v-if="session.canApprove && task.status !== 'rejected'" @click="act(task.id,'reject')">否决</button>
        <button v-if="session.canApprove && task.status === 'approved'" @click="act(task.id,'execute')">执行（写回 WordPress）</button>
        <button v-if="session.canApprove && task.applied_to_origin && task.rollback_supported" @click="act(task.id,'rollback')">撤销并回滚</button>
        <RouterLink v-if="task.trace_id" class="underline" :to="`/sites/${route.params.id}/traces/${task.trace_id}`">执行链</RouterLink>
      </div>
    </article>
  </div>
</template>
