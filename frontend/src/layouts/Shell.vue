<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { api } from '../api'
import { useSession } from '../stores/session'

const session = useSession()
const route = useRoute()
const router = useRouter()
const drawer = ref(false)

onMounted(async () => {
  if (!session.user) await session.load()
})

async function logout() {
  try {
    await api.post('/auth/logout')
  } catch {
    // 即使服务端登出失败，也清理本地会话。
  }
  localStorage.removeItem('aiseo_token')
  localStorage.removeItem('aiseo_site')
  session.$reset()
  router.push('/login')
}

const siteBase = computed(() => (session.current ? `/sites/${session.current.id}` : ''))
const siteMenu: [string, string][] = [
  ['概览', ''],
  ['搜索表现', '/gsc'],
  ['扫描', '/crawl'],
  ['技术问题', '/issues'],
  ['关键词机会', '/keywords'],
  ['任务中心', '/tasks'],
  ['内容草稿', '/content'],
  ['WordPress 自动化', '/integrations'],
  ['竞品', '/competitors'],
  ['外链', '/backlinks'],
  ['PageSpeed', '/pagespeed'],
  ['GA4', '/ga4'],
  ['SERP 查询', '/serp'],
  ['效果', '/effects'],
  ['报告', '/reports'],
  ['策略记忆', '/strategy'],
]
const groups = computed(() => {
  const items: { label: string; to: string; siteScoped?: boolean }[] = [
    { label: '今日待办', to: '/' },
    { label: '网站', to: '/sites' },
  ]
  if (session.current) {
    items.push(...siteMenu.map(([label, path]) => ({ label, to: `${siteBase.value}${path}`, siteScoped: true })))
  } else {
    items.push(...siteMenu.map(([label]) => ({ label, to: '/sites', siteScoped: true })))
  }
  return items
})

function isActive(to: string) {
  return to === '/' ? route.path === '/' : route.path.startsWith(to)
}
function switchSite(event: Event) {
  const id = Number((event.target as HTMLSelectElement).value)
  session.choose(id)
  if (siteBase.value) {
    // 站点上下文切换后保留当前子路由
    const suffix = route.path.split('/').slice(3).join('/')
    window.location.assign(`/sites/${id}${suffix ? '/' + suffix : ''}`)
  }
}
</script>

<template>
  <div class="min-h-screen bg-background text-foreground">
    <aside
      class="fixed inset-y-0 left-0 z-30 w-60 border-r border-border bg-card p-3 flex flex-col gap-1 transition-transform lg:translate-x-0"
      :class="drawer ? 'translate-x-0' : '-translate-x-full'"
    >
      <div class="px-2 py-3">
        <div class="text-xs tracking-[0.2em] text-muted-foreground">AI SEO MANAGER</div>
        <div class="text-lg font-semibold">管理台</div>
      </div>
      <nav class="flex-1 overflow-y-auto text-sm">
        <RouterLink
          v-for="item in groups"
          :key="item.label"
          :to="item.to"
          class="block rounded px-3 py-2 hover:bg-accent"
          :class="isActive(item.to) && (!item.siteScoped || session.current) ? 'bg-accent text-primary font-medium' : ''"
          @click="drawer = false"
        >{{ item.label }}</RouterLink>
        <template v-if="session.isAdmin">
          <div class="mt-4 px-3 text-xs text-muted-foreground">管理员</div>
          <RouterLink to="/ai" class="block rounded px-3 py-2 hover:bg-accent" :class="isActive('/ai') ? 'bg-accent text-primary font-medium' : ''" @click="drawer = false">AI 管理</RouterLink>
        </template>
        <RouterLink to="/settings" class="block rounded px-3 py-2 hover:bg-accent" :class="isActive('/settings') ? 'bg-accent text-primary font-medium' : ''" @click="drawer = false">设置与合规</RouterLink>
      </nav>
      <div class="border-t border-border px-3 py-3 text-xs text-muted-foreground">
        {{ session.user?.name }} · {{ session.role }}
      </div>
    </aside>

    <div class="lg:pl-60">
      <header class="sticky top-0 z-20 flex h-14 items-center gap-3 border-b border-border bg-card px-4">
        <button class="rounded border border-border px-2 py-1 text-sm lg:hidden" @click="drawer = !drawer">菜单</button>
        <div class="flex items-center gap-2">
          <span class="text-xs text-muted-foreground">当前站点</span>
          <select
            v-if="session.sites.length"
            class="rounded border border-input bg-card px-2 py-1 text-sm"
            :value="session.current?.id"
            @change="switchSite"
          >
            <option v-for="site in session.sites" :key="site.id" :value="site.id">{{ site.name }}</option>
          </select>
          <RouterLink v-else to="/sites" class="text-sm text-primary">添加网站</RouterLink>
        </div>
        <div class="ml-auto flex items-center gap-2 text-sm">
          <span class="hidden text-xs text-muted-foreground sm:inline">{{ session.user?.name }} · {{ session.role }}</span>
          <RouterLink to="/" class="rounded px-2 py-1 hover:bg-accent">通知</RouterLink>
          <button class="rounded border border-border px-2 py-1" @click="logout">退出登录</button>
        </div>
      </header>
      <main class="mx-auto w-full max-w-[1440px] p-4 lg:p-6">
        <router-view />
      </main>
    </div>
  </div>
</template>
