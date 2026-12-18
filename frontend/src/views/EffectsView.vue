<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api } from '../api'

const route = useRoute()
const data = ref<any>(null)
onMounted(async () => { data.value = (await api.get(`/sites/${route.params.id}/effects`)).data.data })
</script>

<template>
  <div>
    <h1 class="text-2xl font-semibold">效果跟踪</h1>
    <p class="text-sm mt-2">{{ data?.note }}</p>
    <article v-for="task in data?.tasks || []" :key="task.id" class="mt-3 rounded border border-line bg-white p-3 text-sm">
      <div class="font-medium">{{ task.title }}</div>
      <div>观察到 {{ task.observation_until }} · {{ task.observation_status }}</div>
      <div>基线 {{ task.baseline_metrics }}</div>
      <div>窗口后 {{ task.after_metrics }}</div>
      <p class="mt-1">{{ task.attribution_note }}</p>
    </article>
  </div>
</template>
