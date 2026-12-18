<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api, errorMessage } from '../api'
import { useSession } from '../stores/session'

const session = useSession()
const providers = ref<any[]>([])
const models = ref<any[]>([])
const prompts = ref<any[]>([])
const routes = ref<any[]>([])
const routeModels = ref<any[]>([])
const budgets = ref<any[]>([])
const costs = ref<any>(null)
const logs = ref<any[]>([])
const message = ref('')
const testResult = ref('')

const providerForm = reactive({ driver: 'openai', name: '', base_url: '', api_key: '' })
const modelForm = reactive({ provider_id: 0, model_name: '', display_name: '', supports_json: true, input_price_per_mtok: 0, output_price_per_mtok: 0 })
const budgetForm = reactive({ site_id: 0, scope: 'ai_monthly', limit_cents: 2000 })
const testForm = reactive({ model_id: 0, prompt: '只回复 JSON：{"ok":true}' })

async function load() {
  if (!session.isAdmin) return
  const [p, m, pr, r, b, c, l] = await Promise.all([
    api.get('/admin/ai/providers'),
    api.get('/admin/ai/models'),
    api.get('/admin/ai/prompts'),
    api.get('/admin/ai/routes'),
    api.get('/admin/ai/budgets'),
    api.get('/admin/ai/costs'),
    api.get('/admin/ai/logs'),
  ])
  providers.value = p.data.data
  models.value = m.data.data
  prompts.value = pr.data.data
  routes.value = r.data.data.routes
  routeModels.value = r.data.data.models
  budgets.value = b.data.data
  costs.value = c.data.data
  logs.value = l.data.data
  if (!modelForm.provider_id && providers.value[0]) modelForm.provider_id = providers.value[0].id
  if (!testForm.model_id && models.value[0]) testForm.model_id = models.value[0].id
  if (!budgetForm.site_id && session.sites[0]) budgetForm.site_id = session.sites[0].id
}
onMounted(load)

async function act(fn: () => Promise<void>) {
  message.value = ''
  try { await fn(); await load() } catch (err) { message.value = errorMessage(err) }
}
function createProvider() {
  return act(async () => {
    await api.post('/admin/ai/providers', providerForm)
    providerForm.name = ''; providerForm.base_url = ''; providerForm.api_key = ''
    message.value = '供应商已创建'
  })
}
function toggleProvider(item: any) {
  return act(async () => { await api.put(`/admin/ai/providers/${item.id}`, { enabled: !item.enabled }) })
}
function deleteProvider(item: any) {
  return act(async () => { await api.delete(`/admin/ai/providers/${item.id}`); message.value = '供应商已删除' })
}
function createModel() {
  return act(async () => {
    await api.post('/admin/ai/models', modelForm)
    modelForm.model_name = ''; modelForm.display_name = ''
    message.value = '模型已创建'
  })
}
function toggleModel(item: any) {
  return act(async () => { await api.put(`/admin/ai/models/${item.id}`, { enabled: !item.enabled }) })
}
function savePrompt(item: any) {
  return act(async () => { await api.put(`/admin/ai/prompts/${item.id}`, { system_prompt: item.system_prompt, prompt_version: item.prompt_version }); message.value = '提示词已保存' })
}
function saveRoutes() {
  return act(async () => {
    await api.put('/admin/ai/routes', { routes: routes.value.map((r: any) => ({ role: r.role, primary_model_id: r.primary_model_id || null, fallback_model_id: r.fallback_model_id || null, require_json: !!r.require_json })) })
    message.value = '模型路由已保存'
  })
}
function saveBudget() {
  return act(async () => { await api.put('/admin/ai/budgets', budgetForm); message.value = '预算已保存' })
}
function clearCache() {
  return act(async () => { await api.post('/admin/ai/cache/clear'); message.value = '缓存已清空' })
}
function testRun() {
  return act(async () => {
    const { data } = await api.post('/admin/ai/test-run', testForm)
    testResult.value = JSON.stringify(data.data.result, null, 2)
  })
}
async function exerciseQueue() {
  message.value = 'P0 排在大量 P3 之前：' + JSON.stringify((await api.post('/admin/ai/queue/exercise')).data.data.order_head)
}
async function exerciseBudget() {
  try { message.value = JSON.stringify((await api.post('/admin/ai/budgets/exercise')).data.data, null, 2) }
  catch (err) { message.value = errorMessage(err) }
}
</script>

<template>
  <div>
    <h1 class="text-xl font-semibold">AI 管理</h1>
    <p v-if="!session.isAdmin" class="mt-2 text-sm text-muted-foreground">只有系统管理员可以管理供应商、模型、路由、预算与队列。</p>
    <p v-if="message" class="mt-3 rounded border border-border bg-accent px-3 py-2 text-sm">{{ message }}</p>

    <template v-if="session.isAdmin">
      <section class="mt-6 rounded-xl border border-border bg-card p-4">
        <h2 class="font-medium">供应商</h2>
        <p class="text-xs text-muted-foreground">只使用第三方 API，不支持本地模型。密钥仅保存在服务端并加密。</p>
        <ul class="mt-3 space-y-2 text-sm">
          <li v-for="item in providers" :key="item.id" class="flex flex-wrap items-center gap-2 rounded border border-border px-3 py-2">
            <span class="font-medium">{{ item.name }}</span>
            <span class="text-xs text-muted-foreground">{{ item.driver }} · {{ item.has_key ? '已配置密钥' : '未配置密钥' }}</span>
            <span class="text-xs" :class="item.enabled ? 'text-success' : 'text-muted-foreground'">{{ item.enabled ? '启用' : '停用' }}</span>
            <div class="ml-auto flex gap-2">
              <button class="rounded border border-border px-2 py-1 text-xs" @click="toggleProvider(item)">{{ item.enabled ? '停用' : '启用' }}</button>
              <button class="rounded border border-destructive px-2 py-1 text-xs text-destructive" @click="deleteProvider(item)">删除</button>
            </div>
          </li>
          <li v-if="!providers.length" class="text-muted-foreground">还没有供应商。</li>
        </ul>
        <form class="mt-4 grid gap-2 sm:grid-cols-2" @submit.prevent="createProvider">
          <input v-model="providerForm.name" placeholder="名称" class="rounded border border-input bg-card px-3 py-2 text-sm" required />
          <select v-model="providerForm.driver" class="rounded border border-input bg-card px-3 py-2 text-sm">
            <option value="openai">openai</option>
            <option value="deepseek">deepseek</option>
            <option value="anthropic">anthropic</option>
            <option value="gemini">gemini</option>
          </select>
          <input v-model="providerForm.base_url" placeholder="Base URL（可选）" class="rounded border border-input bg-card px-3 py-2 text-sm" />
          <input v-model="providerForm.api_key" type="password" placeholder="API Key（可选）" class="rounded border border-input bg-card px-3 py-2 text-sm" />
          <button class="rounded bg-primary px-3 py-2 text-sm text-primary-foreground sm:col-span-2">添加供应商</button>
        </form>
      </section>

      <section class="mt-4 rounded-xl border border-border bg-card p-4">
        <h2 class="font-medium">模型</h2>
        <ul class="mt-3 space-y-2 text-sm">
          <li v-for="item in models" :key="item.id" class="flex flex-wrap items-center gap-2 rounded border border-border px-3 py-2">
            <span class="font-medium">{{ item.display_name }}</span>
            <span class="text-xs text-muted-foreground">{{ item.provider?.name }} · {{ item.model_name }} · JSON {{ item.supports_json ? '是' : '否' }} · 已验证 {{ item.verified_capabilities ? '是' : '否' }}</span>
            <div class="ml-auto flex gap-2">
              <button class="rounded border border-border px-2 py-1 text-xs" @click="toggleModel(item)">{{ item.enabled ? '停用' : '启用' }}</button>
            </div>
          </li>
          <li v-if="!models.length" class="text-muted-foreground">还没有模型。</li>
        </ul>
        <form class="mt-4 grid gap-2 sm:grid-cols-2" @submit.prevent="createModel">
          <select v-model.number="modelForm.provider_id" class="rounded border border-input bg-card px-3 py-2 text-sm">
            <option v-for="p in providers" :key="p.id" :value="p.id">{{ p.name }}</option>
          </select>
          <input v-model="modelForm.model_name" placeholder="模型标识 如 gpt-4o-mini" class="rounded border border-input bg-card px-3 py-2 text-sm" required />
          <input v-model="modelForm.display_name" placeholder="显示名称" class="rounded border border-input bg-card px-3 py-2 text-sm" required />
          <input v-model.number="modelForm.input_price_per_mtok" type="number" step="0.0001" placeholder="输入价 / MTok" class="rounded border border-input bg-card px-3 py-2 text-sm" />
          <input v-model.number="modelForm.output_price_per_mtok" type="number" step="0.0001" placeholder="输出价 / MTok" class="rounded border border-input bg-card px-3 py-2 text-sm" />
          <label class="flex items-center gap-2 text-sm"><input v-model="modelForm.supports_json" type="checkbox" /> 支持 JSON</label>
          <button class="rounded bg-primary px-3 py-2 text-sm text-primary-foreground sm:col-span-2">添加模型</button>
        </form>
      </section>

      <section class="mt-4 rounded-xl border border-border bg-card p-4">
        <h2 class="font-medium">模型路由</h2>
        <div class="mt-3 overflow-auto">
          <table class="w-full text-sm">
            <thead class="bg-muted text-left"><tr><th class="p-2">角色</th><th class="p-2">主模型</th><th class="p-2">备用模型</th><th class="p-2">要求 JSON</th></tr></thead>
            <tbody>
              <tr v-for="item in routes" :key="item.role" class="border-t border-border">
                <td class="p-2">{{ item.role }}</td>
                <td class="p-2">
                  <select v-model.number="item.primary_model_id" class="rounded border border-input bg-card px-2 py-1">
                    <option :value="null">未设置</option>
                    <option v-for="m in routeModels" :key="m.id" :value="m.id">{{ m.display_name }}</option>
                  </select>
                </td>
                <td class="p-2">
                  <select v-model.number="item.fallback_model_id" class="rounded border border-input bg-card px-2 py-1">
                    <option :value="null">未设置</option>
                    <option v-for="m in routeModels" :key="m.id" :value="m.id">{{ m.display_name }}</option>
                  </select>
                </td>
                <td class="p-2"><input v-model="item.require_json" type="checkbox" /></td>
              </tr>
              <tr v-if="!routes.length"><td colspan="4" class="p-3 text-center text-muted-foreground">还没有配置路由</td></tr>
            </tbody>
          </table>
        </div>
        <button class="mt-3 rounded bg-primary px-3 py-2 text-sm text-primary-foreground" @click="saveRoutes">保存路由</button>
      </section>

      <section class="mt-4 rounded-xl border border-border bg-card p-4">
        <h2 class="font-medium">提示词</h2>
        <div v-for="item in prompts" :key="item.id" class="mt-3 rounded border border-border p-3">
          <div class="flex items-center justify-between text-sm">
            <span class="font-medium">{{ item.label }} <span class="text-xs text-muted-foreground">{{ item.role }}</span></span>
            <span class="text-xs text-muted-foreground">v{{ item.prompt_version }}</span>
          </div>
          <textarea v-model="item.system_prompt" rows="3" class="mt-2 w-full rounded border border-input bg-card px-2 py-1 text-sm"></textarea>
          <button class="mt-2 rounded border border-border px-2 py-1 text-xs" @click="savePrompt(item)">保存</button>
        </div>
      </section>

      <section class="mt-4 rounded-xl border border-border bg-card p-4">
        <h2 class="font-medium">预算与成本</h2>
        <div class="mt-2 text-sm text-muted-foreground">累计花费 {{ costs?.total?.cost_cents ?? 0 }} 美分 · 调用 {{ costs?.total?.calls ?? 0 }} 次 · 输入 {{ costs?.total?.input_tokens ?? 0 }} / 输出 {{ costs?.total?.output_tokens ?? 0 }} tokens</div>
        <ul class="mt-3 space-y-1 text-sm">
          <li v-for="b in budgets" :key="b.id" class="rounded border border-border px-3 py-2">{{ b.site_name }} · {{ b.scope }} · {{ b.spent_cents }} / {{ b.limit_cents }} 美分</li>
          <li v-if="!budgets.length" class="text-muted-foreground">还没有预算记录。</li>
        </ul>
        <form class="mt-3 flex flex-wrap items-end gap-2" @submit.prevent="saveBudget">
          <select v-if="session.sites.length" v-model.number="budgetForm.site_id" class="rounded border border-input bg-card px-2 py-2 text-sm">
            <option v-for="s in session.sites" :key="s.id" :value="s.id">{{ s.name }}</option>
          </select>
          <span v-else class="py-2 text-sm text-muted-foreground">还没有站点，添加网站后才能设置预算。</span>
          <input v-model="budgetForm.scope" placeholder="scope" class="rounded border border-input bg-card px-2 py-2 text-sm" />
          <input v-model.number="budgetForm.limit_cents" type="number" min="0" placeholder="限额（美分）" class="rounded border border-input bg-card px-2 py-2 text-sm" />
          <button class="rounded bg-primary px-3 py-2 text-sm text-primary-foreground" :disabled="!session.sites.length">保存预算</button>
        </form>
      </section>

      <section class="mt-4 rounded-xl border border-border bg-card p-4">
        <h2 class="font-medium">测试与运维</h2>
        <div class="mt-2 flex flex-wrap gap-2">
          <button class="rounded border border-border px-3 py-2 text-sm" @click="exerciseQueue">演练 P0 与 P3 队列</button>
          <button class="rounded border border-border px-3 py-2 text-sm" @click="exerciseBudget">演练并发预算预留</button>
          <button class="rounded border border-border px-3 py-2 text-sm" @click="clearCache">清空缓存</button>
        </div>
        <form v-if="models.length" class="mt-3 flex flex-wrap items-end gap-2" @submit.prevent="testRun">
          <select v-model.number="testForm.model_id" class="rounded border border-input bg-card px-2 py-2 text-sm">
            <option v-for="m in models" :key="m.id" :value="m.id">{{ m.display_name }}</option>
          </select>
          <input v-model="testForm.prompt" class="min-w-[240px] flex-1 rounded border border-input bg-card px-2 py-2 text-sm" />
          <button class="rounded bg-primary px-3 py-2 text-sm text-primary-foreground">运行测试</button>
        </form>
        <p v-else class="mt-3 text-sm text-muted-foreground">还没有可用模型，先在上方添加模型。</p>
        <pre v-if="testResult" class="mt-3 whitespace-pre-wrap rounded border border-border bg-muted p-3 text-xs">{{ testResult }}</pre>
        <h3 class="mt-4 font-medium">调用日志</h3>
        <ul class="mt-2 space-y-1 text-xs">
          <li v-for="item in logs" :key="item.id" class="rounded border border-border px-2 py-1">{{ item.created_at }} · {{ item.agent_role }} · {{ item.status }} · {{ item.estimated_cost_cents }} 美分</li>
          <li v-if="!logs.length" class="text-muted-foreground">还没有调用记录。</li>
        </ul>
      </section>
    </template>
  </div>
</template>
