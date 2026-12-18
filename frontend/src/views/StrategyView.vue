<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api } from '../api'
import { useSession } from '../stores/session'

const route = useRoute()
const session = useSession()
const data = ref<any>(null)
const goal = ref('继续清理可索引性问题')

async function load() { data.value = (await api.get(`/sites/${route.params.id}/seo/strategies`)).data.data }
onMounted(load)
async function save() {
  await api.put(`/sites/${route.params.id}/seo/strategies/current`, { stage_label: '当前阶段', summary: goal.value, goals: [goal.value] })
  await load()
}
</script>

<template>
  <div>
    <h1 class="text-2xl font-semibold">策略记忆</h1>
    <p class="text-sm text-stone-600">{{ data?.note }}</p>
    <article class="mt-3 rounded border border-line bg-white p-3 text-sm">
      <div class="font-medium">{{ data?.current?.stage_label }}</div>
      <div>{{ data?.current?.summary }}</div>
    </article>
    <form v-if="session.canApprove" class="mt-3 flex gap-2" @submit.prevent="save">
      <input v-model="goal" class="flex-1 rounded border border-line px-3 py-2" />
      <button class="rounded bg-primary text-primary-foreground px-3">更新目标</button>
    </form>
    <ul class="mt-4 space-y-2 text-sm">
      <li v-for="item in data?.memories || []" :key="item.id" class="rounded border border-line bg-white p-3">{{ item.memory_type }} · {{ item.title }}</li>
    </ul>
  </div>
</template>
