<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { useRoute, RouterLink } from 'vue-router'
import { api } from '../api'
import { useSession } from '../stores/session'

const route = useRoute()
const session = useSession()
const data = ref<any>(null)

async function load() {
  const id = route.params.id
  session.choose(Number(id))
  data.value = (await api.get(`/sites/${id}/overview`)).data.data
}
onMounted(load)
watch(() => route.params.id, load)
</script>

<template>
  <div v-if="data">
    <h1 class="text-2xl font-semibold">{{ data.site.name }}</h1>
    <p class="text-sm text-stone-600 mt-1">{{ data.gsc.disclaimer }}</p>
    <div v-if="data.site.gsc_status !== 'connected'" class="mt-3 rounded border border-border bg-accent p-3 text-sm">缺少搜索表现数据。可以先做已验证站点的扫描，机会分析需要 GSC。</div>
    <div class="grid md:grid-cols-4 gap-3 mt-4">
      <div class="rounded-xl bg-white border border-line p-4"><div class="text-xs text-stone-500">点击</div><div class="text-2xl num">{{ data.gsc.clicks }}</div></div>
      <div class="rounded-xl bg-white border border-line p-4"><div class="text-xs text-stone-500">展示</div><div class="text-2xl num">{{ data.gsc.impressions }}</div></div>
      <div class="rounded-xl bg-white border border-line p-4"><div class="text-xs text-stone-500">健康分</div><div class="text-2xl num">{{ data.score?.score ?? '—' }}</div></div>
      <div class="rounded-xl bg-white border border-line p-4"><div class="text-xs text-stone-500">月预算（美分）</div><div class="text-2xl num">{{ data.budget?.spent_cents ?? 0 }} / {{ data.budget?.limit_cents ?? 0 }}</div></div>
    </div>
    <section class="mt-6">
      <h2 class="font-medium">扫描</h2>
      <p class="text-sm text-stone-600">{{ data.crawl ? data.crawl.status + ' · ' + data.crawl.pages_fetched + ' 页' : '还没有抓取任务，可先发起一次扫描。' }} GSC 看板不依赖扫描完成。</p>
    </section>
    <section class="mt-4">
      <h2 class="font-medium">主要技术问题</h2>
      <ul class="mt-2 space-y-2">
        <li v-for="issue in data.top_issues" :key="issue.id" class="text-sm rounded border border-line bg-white px-3 py-2">{{ issue.severity }} · {{ issue.code }} · {{ issue.url }}</li>
      </ul>
    </section>
    <section class="mt-4">
      <h2 class="font-medium">关键词机会</h2>
      <p class="text-xs text-stone-500">搜索量未知。位置是 GSC 平均排名。</p>
      <ul class="mt-2 space-y-2">
        <li v-for="item in data.opportunities" :key="item.id" class="text-sm rounded border border-line bg-white px-3 py-2">{{ item.keyword }} · {{ item.code }} · 展示 {{ item.impressions }} · 平均排名 {{ item.position }}</li>
      </ul>
    </section>
    <RouterLink class="inline-block mt-4 text-sm underline" :to="`/sites/${data.site.id}/gsc`">打开搜索表现</RouterLink>
  </div>
</template>
