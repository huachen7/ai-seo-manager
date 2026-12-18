<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api } from '../api'
import { useSession } from '../stores/session'

const route = useRoute()
const session = useSession()
const rows = ref<any[]>([])
const note = ref('')
const monitor = ref<any>(null)
const keyword = ref('')

async function load() {
  const res = await api.get(`/sites/${route.params.id}/keywords/opportunities`)
  rows.value = res.data.data
  note.value = res.data.meta?.note || ''
  monitor.value = (await api.get(`/sites/${route.params.id}/rankings`)).data.data
}
onMounted(load)
async function refresh() {
  await api.post(`/sites/${route.params.id}/keywords/research`)
  await load()
}
async function add() {
  await api.post(`/sites/${route.params.id}/rankings/monitor-list`, { keyword: keyword.value })
  keyword.value = ''
  await load()
}
</script>

<template>
  <div>
    <h1 class="text-2xl font-semibold">关键词机会</h1>
    <p class="text-sm mt-2 rounded bg-accent border border-border p-3">{{ note }} GSC 未见 ≠ 无需求。</p>
    <button v-if="session.canOperate" class="mt-3 rounded bg-primary text-primary-foreground px-3 py-2 text-sm" @click="refresh">按当前 GSC 重算</button>
    <ul class="mt-4 space-y-2">
      <li v-for="row in rows" :key="row.id" class="rounded border border-line bg-white p-3 text-sm">
        <div class="font-medium">{{ row.keyword }} · {{ row.code }} · 分数 {{ row.score }}</div>
        <div>展示 {{ row.impressions }} · 点击 {{ row.clicks }} · GSC 平均排名 {{ row.position }} · 搜索量 未知</div>
        <div class="text-stone-600">{{ row.reason }}</div>
      </li>
    </ul>
    <h2 class="mt-6 font-medium">监控词</h2>
    <p class="text-sm text-stone-600">{{ monitor?.note }}</p>
    <ul class="text-sm mt-2"><li v-for="item in monitor?.monitor || []" :key="item.id">{{ item.keyword }} · {{ item.source }}</li></ul>
    <form v-if="session.canOperate" class="mt-3 flex gap-2" @submit.prevent="add">
      <input v-model="keyword" class="rounded border border-line px-3 py-2" placeholder="加入监控名单" />
      <button class="rounded bg-primary text-primary-foreground px-3">添加</button>
    </form>
  </div>
</template>
