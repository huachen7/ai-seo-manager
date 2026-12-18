<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { api } from '../api'

const route = useRoute()
const report = ref<any>(null)
const loaded = ref(false)

async function load() {
  loaded.value = false
  report.value = (await api.get(`/sites/${route.params.id}/seo/report`)).data.data
  loaded.value = true
}
onMounted(load)
watch(() => route.params.id, load)
</script>

<template>
  <div>
    <h1 class="text-xl font-semibold">报告</h1>
    <p class="mt-1 text-sm text-muted-foreground">报告来自最近一次规则检测，分数只反映已抓取页面。</p>

    <div v-if="!loaded" class="mt-4 h-24 animate-pulse rounded-xl bg-muted"></div>
    <div v-else-if="!report" class="mt-4 rounded-xl border border-border bg-card p-6 text-center text-sm text-muted-foreground">
      还没有审计报告。先到「技术问题」页运行一次检测。
    </div>
    <template v-else>
      <div class="mt-4 grid gap-3 sm:grid-cols-3">
        <div class="rounded-xl border border-border bg-card p-4">
          <div class="text-xs text-muted-foreground">健康分</div>
          <div class="text-2xl font-semibold num">{{ report.score ?? '—' }}</div>
        </div>
        <div class="rounded-xl border border-border bg-card p-4">
          <div class="text-xs text-muted-foreground">问题数</div>
          <div class="text-2xl font-semibold num">{{ report.issue_count ?? '—' }}</div>
        </div>
        <div class="rounded-xl border border-border bg-card p-4">
          <div class="text-xs text-muted-foreground">完成时间</div>
          <div class="text-sm num">{{ report.finished_at ?? '—' }}</div>
        </div>
      </div>
      <div class="mt-4 overflow-auto rounded-xl border border-border">
        <table class="w-full text-sm">
          <thead class="bg-muted text-left"><tr><th class="p-2">模块</th><th class="p-2">分数</th></tr></thead>
          <tbody>
            <tr v-for="(value, key) in (report.module_scores || {})" :key="key" class="border-t border-border">
              <td class="p-2">{{ key }}</td>
              <td class="p-2 num">{{ value }}</td>
            </tr>
            <tr v-if="!Object.keys(report.module_scores || {}).length"><td colspan="2" class="p-3 text-center text-muted-foreground">暂无模块分数</td></tr>
          </tbody>
        </table>
      </div>
    </template>
  </div>
</template>
