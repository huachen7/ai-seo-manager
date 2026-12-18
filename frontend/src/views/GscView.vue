<script setup lang="ts">
import { nextTick, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import * as echarts from 'echarts/core'
import { LineChart } from 'echarts/charts'
import { GridComponent, TooltipComponent, LegendComponent } from 'echarts/components'
import { CanvasRenderer } from 'echarts/renderers'

echarts.use([LineChart, GridComponent, TooltipComponent, LegendComponent, CanvasRenderer])
import { DialogClose, DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle, DialogTrigger } from 'reka-ui'
import { api, errorMessage } from '../api'
import { useSession } from '../stores/session'

const route = useRoute()
const session = useSession()
const status = ref<any>(null)
const series = ref<any>(null)
const queries = ref<any[]>([])
const logs = ref<any[]>([])
const retention = ref<any[]>([])
const properties = ref<any[]>([])
const message = ref('')
const chartEl = ref<HTMLElement | null>(null)
let chart: echarts.ECharts | null = null

function flashFromQuery() {
  const params = new URLSearchParams(window.location.search)
  if (params.get('connected')) message.value = 'Google 授权完成，正在展示搜索数据。'
  const oauth = params.get('oauth')
  if (oauth === 'unconfigured') message.value = '未配置 Google OAuth 客户端，无法连接 Search Console。'
  if (oauth === 'select_property') message.value = '授权成功，但未自动匹配到 Property，请在下方选择并绑定。'
  if (oauth === 'denied') message.value = 'Google 授权被拒绝。'
  if (oauth === 'exchange_failed') message.value = 'Google 授权码交换失败，请重试。'
}

async function load() {
  const id = route.params.id
  const [s, a, q, l, r] = await Promise.all([
    api.get(`/sites/${id}/gsc/status`),
    api.get(`/sites/${id}/gsc/analytics`),
    api.get(`/sites/${id}/gsc/queries`),
    api.get(`/sites/${id}/gsc/sync-logs`),
    api.get(`/sites/${id}/gsc/retention`),
  ])
  status.value = s.data.data
  series.value = a.data.data
  queries.value = q.data.data
  logs.value = l.data.data
  retention.value = r.data.data
  await nextTick()
  if (chartEl.value) {
    chart?.dispose()
    chart = echarts.init(chartEl.value)
    const rows = series.value.series || []
    chart.setOption({
      tooltip: { trigger: 'axis' },
      legend: { data: ['点击', '展示'] },
      xAxis: { type: 'category', data: rows.map((row: any) => row.date) },
      yAxis: [{ type: 'value' }, { type: 'value' }],
      series: [
        { name: '点击', type: 'line', data: rows.map((row: any) => Number(row.clicks)) },
        { name: '展示', type: 'line', yAxisIndex: 1, data: rows.map((row: any) => Number(row.impressions)) },
      ],
    })
  }
}
onMounted(() => { flashFromQuery(); load() })
watch(() => route.params.id, load)

async function connectGoogle() {
  message.value = ''
  try {
    const { data } = await api.post('/integrations/google/start', { site_id: Number(route.params.id) })
    window.location.href = data.data.url
  } catch (err) {
    message.value = errorMessage(err)
  }
}
async function loadProperties() {
  message.value = ''
  try {
    const { data } = await api.get(`/sites/${route.params.id}/gsc/properties`)
    properties.value = data.data.properties
    if (!data.data.configured) message.value = data.data.message
    else if (!properties.value.length) message.value = '该 Google 账号下没有已验证的 Search Console 站点。'
  } catch (err) { message.value = errorMessage(err) }
}
async function bindProperty(uri: string) {
  message.value = ''
  try {
    await api.post(`/sites/${route.params.id}/gsc/properties/bind`, { property_uri: uri })
    await session.load()
    await load()
    message.value = 'Property 已绑定并完成同步。'
  } catch (err) { message.value = errorMessage(err) }
}
async function sync() {
  message.value = ''
  try {
    await api.post(`/sites/${route.params.id}/gsc/sync`)
    await load()
  } catch (err) { message.value = errorMessage(err) }
}
async function unbind() {
  await api.delete(`/sites/${route.params.id}/gsc/unbind`)
  await session.load()
  await load()
}
async function purge() {
  const { data } = await api.post(`/sites/${route.params.id}/gsc/retention/run`)
  message.value = data.data.message || '清理任务已执行'
  await load()
}
</script>

<template>
  <div>
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-xl font-semibold">搜索表现</h1>
        <p class="mt-1 text-sm text-muted-foreground">{{ status?.disclaimer }} 数据通常延迟 2～3 天。</p>
      </div>
      <span v-if="status" class="rounded-full border border-border px-3 py-1 text-xs" :class="status.gsc_status === 'connected' ? 'text-success' : 'text-warning'">
        {{ status.gsc_status === 'connected' ? '已连接 GSC' : '未连接 GSC' }}
      </span>
    </div>

    <p v-if="message" class="mt-3 rounded border border-border bg-accent px-3 py-2 text-sm">{{ message }}</p>

    <div class="mt-4 flex flex-wrap gap-2" v-if="session.canApprove">
      <button v-if="status?.oauth_configured" class="rounded bg-primary px-3 py-2 text-sm text-primary-foreground" @click="connectGoogle">
        {{ status?.gsc_status === 'connected' ? '重新授权 Google' : '连接 Google Search Console' }}
      </button>
      <button class="rounded border border-border px-3 py-2 text-sm" @click="loadProperties">读取可用 Property</button>
      <button v-if="status?.gsc_status === 'connected'" class="rounded border border-border px-3 py-2 text-sm" @click="sync">立即同步</button>
      <DialogRoot v-if="status?.gsc_status === 'connected'">
        <DialogTrigger class="rounded border border-destructive px-3 py-2 text-sm text-destructive">解绑并销毁 Token</DialogTrigger>
        <DialogPortal>
          <DialogOverlay class="fixed inset-0 bg-black/40" />
          <DialogContent class="fixed left-1/2 top-1/2 w-[90vw] max-w-md -translate-x-1/2 -translate-y-1/2 rounded-xl bg-card p-5">
            <DialogTitle class="font-medium">确认解绑</DialogTitle>
            <DialogDescription class="mt-2 text-sm text-muted-foreground">Access / Refresh Token 会立刻销毁，之后不能再调用 Google。搜索明细进入保留期。</DialogDescription>
            <div class="mt-4 flex gap-2">
              <DialogClose class="rounded border border-border px-3 py-2 text-sm" @click="unbind">确认销毁</DialogClose>
              <DialogClose class="rounded px-3 py-2 text-sm">取消</DialogClose>
            </div>
          </DialogContent>
        </DialogPortal>
      </DialogRoot>
    </div>

    <div v-if="!status?.oauth_configured" class="mt-4 rounded-xl border border-border bg-card p-4 text-sm">
      未配置 Google OAuth 客户端。请在 <span class="font-mono">backend/.env</span> 设置
      <span class="font-mono">GOOGLE_CLIENT_ID</span>、<span class="font-mono">GOOGLE_CLIENT_SECRET</span>、
      <span class="font-mono">GOOGLE_REDIRECT_URI</span> 后重新连接，系统不会用假数据填充看板。
    </div>

    <div v-if="properties.length" class="mt-4 rounded-xl border border-border bg-card p-4">
      <h2 class="font-medium">可用 Property</h2>
      <ul class="mt-2 space-y-2 text-sm">
        <li v-for="item in properties" :key="item.property_uri" class="flex flex-wrap items-center justify-between gap-2 rounded border border-border px-3 py-2">
          <span>
            {{ item.property_uri }}
            <span class="text-xs text-muted-foreground">· {{ item.permission_level }} · {{ item.property_type }}</span>
          </span>
          <span v-if="item.is_bound" class="text-xs text-success">已绑定</span>
          <button v-else class="rounded border border-border px-2 py-1 text-xs" @click="bindProperty(item.property_uri)">绑定</button>
        </li>
      </ul>
    </div>

    <div ref="chartEl" class="mt-4 h-64 rounded-xl border border-border bg-card"></div>
    <p v-if="series && !(series.series || []).length" class="mt-2 text-sm text-muted-foreground">
      尚无已入库的搜索数据。连接 GSC 并同步后会显示真实曲线，不绘制占位假曲线。
    </p>

    <h2 class="mt-6 font-medium">查询</h2>
    <p class="text-xs text-muted-foreground">GSC 未见 ≠ 无需求。平均排名不是实时 SERP。搜索量：未知。</p>
    <div class="mt-2 overflow-auto rounded-xl border border-border">
      <table class="w-full text-sm">
        <thead class="bg-muted text-left">
          <tr><th class="p-2">查询</th><th class="p-2">点击</th><th class="p-2">展示</th><th class="p-2">CTR</th><th class="p-2">GSC 平均排名</th><th class="p-2">修订</th></tr>
        </thead>
        <tbody>
          <tr v-for="row in queries" :key="row.query + row.page" class="border-t border-border">
            <td class="p-2">{{ row.query }}<div class="text-xs text-muted-foreground">{{ row.page }}</div></td>
            <td class="p-2 num">{{ row.clicks }}</td>
            <td class="p-2 num">{{ row.impressions }}</td>
            <td class="p-2 num">{{ row.ctr ?? '—' }}</td>
            <td class="p-2 num">{{ row.position ?? '—' }}</td>
            <td class="p-2">{{ row.revision_count > 1 ? '已修订' : '' }}</td>
          </tr>
          <tr v-if="!queries.length"><td class="p-4 text-center text-muted-foreground" colspan="6">暂无查询数据</td></tr>
        </tbody>
      </table>
    </div>

    <h2 class="mt-6 font-medium">撤销后的清理</h2>
    <article v-for="job in retention" :key="job.id" class="mt-2 rounded-xl border border-border bg-card p-3 text-sm">
      <div>{{ job.status }} · {{ job.audit_note }}</div>
      <div v-if="job.status === 'scheduled'">历史搜索数据将于 {{ job.purge_after }} 清理。</div>
      <div v-else>已清理 {{ job.rows_deleted }} 行。</div>
      <button v-if="session.canApprove" class="mt-2 underline" @click="purge">执行保留期清理</button>
    </article>
  </div>
</template>
