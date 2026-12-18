<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { api } from '../api'

const board = ref<any>(null)
onMounted(async () => {
  board.value = (await api.get('/dashboard')).data.data
})
</script>

<template>
  <div>
    <h1 class="text-2xl font-semibold">今日待办</h1>
    <p class="text-sm text-stone-600 mt-1">先看异常和待审核，再看汇总。{{ board?.copy?.gsc }}</p>
    <div class="grid md:grid-cols-3 gap-3 mt-5">
      <div class="rounded-xl bg-white border border-line p-4"><div class="text-sm text-stone-500">站点</div><div class="text-3xl num">{{ board?.sites ?? '—' }}</div></div>
      <div class="rounded-xl bg-white border border-line p-4"><div class="text-sm text-stone-500">未关闭技术问题</div><div class="text-3xl num">{{ board?.open_issues ?? '—' }}</div></div>
      <div class="rounded-xl bg-white border border-line p-4"><div class="text-sm text-stone-500">待审核任务</div><div class="text-3xl num">{{ board?.pending_tasks ?? '—' }}</div></div>
    </div>
    <div class="mt-6 space-y-3">
      <article v-for="(item, i) in board?.todos || []" :key="i" class="rounded-xl border border-line bg-white p-4">
        <div class="text-xs uppercase text-moss">{{ item.level }} · {{ item.kind }}</div>
        <h2 class="font-medium mt-1">{{ item.title }}</h2>
        <p class="text-sm text-stone-600">{{ item.body }}</p>
      </article>
      <p v-if="board && !(board.todos || []).length" class="text-sm text-stone-500">今天没有新的异常。</p>
    </div>
  </div>
</template>
