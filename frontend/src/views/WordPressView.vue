<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api, errorMessage } from '../api'
import { useSession } from '../stores/session'

const route = useRoute()
const session = useSession()
const form = reactive<any>({
  base_url: '',
  username: '',
  app_password: '',
  enabled: false,
  auto_apply_low_risk: false,
  auto_publish: false,
  auto_internal_links: true,
  auto_schema: true,
  auto_submit_index: false,
  indexnow_key: '',
})
const passwordSet = ref(false)
const status = ref('unconfigured')
const lastChecked = ref<string | null>(null)
const message = ref('')
const indexUrl = ref('')

async function load() {
  try {
    const { data } = await api.get(`/sites/${route.params.id}/integrations/wordpress`)
    const row = data.data
    Object.assign(form, {
      base_url: row.base_url || '',
      username: row.username || '',
      app_password: '',
      enabled: row.enabled,
      auto_apply_low_risk: row.auto_apply_low_risk,
      auto_publish: row.auto_publish,
      auto_internal_links: row.auto_internal_links,
      auto_schema: row.auto_schema,
      auto_submit_index: row.auto_submit_index,
      indexnow_key: row.indexnow_key || '',
    })
    passwordSet.value = row.app_password_set
    status.value = row.status
    lastChecked.value = row.last_checked_at
  } catch (err) {
    message.value = errorMessage(err)
  }
}
onMounted(load)

function payload() {
  const body: any = { ...form }
  if (!body.app_password) delete body.app_password
  return body
}
async function save() {
  message.value = ''
  try {
    const { data } = await api.put(`/sites/${route.params.id}/integrations/wordpress`, payload())
    passwordSet.value = data.data.app_password_set
    status.value = data.data.status
    form.app_password = ''
    message.value = '已保存 WordPress 集成配置。'
  } catch (err) { message.value = errorMessage(err) }
}
async function testConnection() {
  message.value = ''
  try {
    const { data } = await api.post(`/sites/${route.params.id}/integrations/wordpress/test`)
    await load()
    message.value = `连接成功：${data.data.user || 'WordPress 用户'}`
  } catch (err) { message.value = errorMessage(err) }
}
async function submitIndex() {
  message.value = ''
  try {
    const { data } = await api.post(`/sites/${route.params.id}/integrations/wordpress/submit-index`, { url: indexUrl.value })
    message.value = `已提交收录：HTTP ${data.data.status}`
  } catch (err) { message.value = errorMessage(err) }
}
</script>

<template>
  <div>
    <h1 class="text-2xl font-semibold">WordPress 自动化</h1>
    <p class="mt-1 text-sm text-muted-foreground">
      使用 WordPress 应用密码（Application Password）连接站点，低风险改动（标题/摘要）可自动写回；发布与高风险改动仍需人工确认。
    </p>
    <p class="mt-2 text-sm">{{ message }}</p>

    <section class="mt-4 rounded-xl border border-border bg-card p-4">
      <div class="flex items-center gap-3 text-sm">
        <span>连接状态：<b>{{ status }}</b></span>
        <span v-if="lastChecked" class="text-muted-foreground">最近检查 {{ lastChecked }}</span>
      </div>
      <div class="mt-3 grid gap-3 md:grid-cols-2">
        <label class="text-sm">
          站点地址
          <input v-model="form.base_url" class="mt-1 w-full rounded border border-input bg-card px-3 py-2" placeholder="https://example.com" />
        </label>
        <label class="text-sm">
          用户名
          <input v-model="form.username" class="mt-1 w-full rounded border border-input bg-card px-3 py-2" placeholder="WordPress 用户名" />
        </label>
        <label class="text-sm">
          应用密码
          <input v-model="form.app_password" type="password" class="mt-1 w-full rounded border border-input bg-card px-3 py-2" :placeholder="passwordSet ? '已保存，留空则不修改' : 'xxxx xxxx xxxx xxxx'" />
        </label>
        <label class="text-sm">
          IndexNow Key（可选）
          <input v-model="form.indexnow_key" class="mt-1 w-full rounded border border-input bg-card px-3 py-2" placeholder="提交收录时使用" />
        </label>
      </div>

      <div class="mt-4 grid gap-2 text-sm md:grid-cols-2">
        <label class="flex items-center gap-2"><input v-model="form.enabled" type="checkbox" /> 启用 WordPress 写回</label>
        <label class="flex items-center gap-2"><input v-model="form.auto_apply_low_risk" type="checkbox" /> 自动应用低风险改标题/摘要</label>
        <label class="flex items-center gap-2"><input v-model="form.auto_publish" type="checkbox" /> 人工确认后自动发布文章</label>
        <label class="flex items-center gap-2"><input v-model="form.auto_internal_links" type="checkbox" /> 发布时自动插入内链</label>
        <label class="flex items-center gap-2"><input v-model="form.auto_schema" type="checkbox" /> 发布时附加 Article Schema</label>
        <label class="flex items-center gap-2"><input v-model="form.auto_submit_index" type="checkbox" /> 发布后自动提交 IndexNow</label>
      </div>

      <div class="mt-4 flex flex-wrap gap-2" v-if="session.canApprove">
        <button class="rounded bg-primary px-3 py-2 text-sm text-primary-foreground" @click="save">保存</button>
        <button class="rounded border border-border px-3 py-2 text-sm" @click="testConnection">测试连接</button>
      </div>
    </section>

    <section class="mt-4 rounded-xl border border-border bg-card p-4" v-if="session.canApprove">
      <h2 class="font-medium">手动提交收录</h2>
      <p class="mt-1 text-xs text-muted-foreground">通过 IndexNow 提交单个 URL。需要先在上方填写 IndexNow Key。</p>
      <div class="mt-2 flex gap-2">
        <input v-model="indexUrl" class="w-full rounded border border-input bg-card px-3 py-2 text-sm" placeholder="https://example.com/page" />
        <button class="rounded border border-border px-3 py-2 text-sm" @click="submitIndex">提交</button>
      </div>
    </section>
  </div>
</template>
