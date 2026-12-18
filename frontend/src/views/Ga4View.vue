<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api, errorMessage } from '../api'
import { useSession } from '../stores/session'

const route = useRoute()
const session = useSession()
const config = ref<any>({})
const propertyId = ref('')
const rows = ref<any[]>([])
const message = ref('')

async function load() {
  const { data } = await api.get(`/sites/${route.params.id}/ga4`)
  config.value = data.data
  propertyId.value = data.data.property_id || ''
}
onMounted(load)

async function save() {
  message.value = ''
  try {
    const { data } = await api.put(`/sites/${route.params.id}/ga4`, { property_id: propertyId.value })
    config.value = data.data
    message.value = '已保存 GA4 Property ID。'
  } catch (err) { message.value = errorMessage(err) }
}
async function report() {
  message.value = ''
  try {
    const { data } = await api.post(`/sites/${route.params.id}/ga4/report`)
    rows.value = data.data.rows || []
  } catch (err) { message.value = errorMessage(err) }
}
</script>

<template>
  <div>
    <h1 class="text-2xl font-semibold">GA4</h1>
    <p class="mt-1 text-sm text-muted-foreground">{{ config.note }}</p>
    <p v-if="message" class="mt-2 text-sm text-destructive">{{ message }}</p>

    <section class="mt-4 rounded-xl border border-border bg-card p-4">
      <div class="text-sm">Google 账号：{{ config.google_connected ? '已连接' : '未连接' }}</div>
      <form class="mt-3 flex flex-wrap items-end gap-2" @submit.prevent="save">
        <label class="flex-1 text-sm">
          GA4 Property ID
          <input v-model="propertyId" class="mt-1 w-full rounded border border-input bg-card px-3 py-2" placeholder="例如 123456789" />
        </label>
        <button v-if="session.canApprove" class="rounded bg-primary px-3 py-2 text-sm text-primary-foreground">保存</button>
        <button type="button" class="rounded border border-border px-3 py-2 text-sm" @click="report">拉取近 28 天</button>
      </form>
      <p class="mt-2 text-xs text-muted-foreground">需要 Google OAuth 授权包含 Analytics 只读权限；未授权时会提示重新授权。</p>
    </section>

    <section v-if="rows.length" class="mt-4 rounded-xl border border-border bg-card p-4">
      <h2 class="font-medium">近 28 天</h2>
      <div class="mt-3 overflow-auto">
        <table class="w-full text-sm">
          <thead class="bg-muted text-left"><tr><th class="p-2">Sessions</th><th class="p-2">Users</th><th class="p-2">Page Views</th></tr></thead>
          <tbody>
            <tr v-for="(row, index) in rows" :key="index" class="border-t border-border">
              <td class="p-2">{{ row.metricValues?.[0]?.value ?? '-' }}</td>
              <td class="p-2">{{ row.metricValues?.[1]?.value ?? '-' }}</td>
              <td class="p-2">{{ row.metricValues?.[2]?.value ?? '-' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
