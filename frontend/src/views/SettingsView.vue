<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { api } from '../api'
import { useSession } from '../stores/session'

const session = useSession()
const users = ref<any[]>([])

onMounted(async () => {
  if (!session.user) await session.load()
  if (session.isAdmin) {
    users.value = (await api.get('/admin/users')).data.data
  }
})
</script>

<template>
  <div>
    <h1 class="text-xl font-semibold">设置与合规</h1>
    <p class="mt-1 text-sm text-muted-foreground">Google 默认范围是 webmasters.readonly。Token 加密保存，解绑后立即销毁。</p>

    <section class="mt-6 rounded-xl border border-border bg-card p-4">
      <h2 class="font-medium">连接状态</h2>
      <div class="mt-2 space-y-1 text-sm">
        <div>Google Search Console：<span :class="session.demo.gsc ? 'text-warning' : 'text-success'">{{ session.demo.gsc ? '未配置客户端' : '已配置' }}</span></div>
        <div>AI 供应商密钥：<span :class="session.demo.ai ? 'text-warning' : 'text-success'">{{ session.demo.ai ? '未配置' : '已配置' }}</span></div>
      </div>
      <p class="mt-2 text-xs text-muted-foreground">未连接时系统展示空状态，不会用样本数据冒充真实结果。</p>
    </section>

    <section v-if="session.isAdmin" class="mt-4 rounded-xl border border-border bg-card p-4">
      <h2 class="font-medium">用户</h2>
      <div class="mt-2 overflow-auto">
        <table class="w-full text-sm">
          <thead class="bg-muted text-left"><tr><th class="p-2">姓名</th><th class="p-2">邮箱</th><th class="p-2">系统角色</th></tr></thead>
          <tbody>
            <tr v-for="user in users" :key="user.id" class="border-t border-border">
              <td class="p-2">{{ user.name }}</td>
              <td class="p-2">{{ user.email }}</td>
              <td class="p-2">{{ user.system_role === 'super_admin' ? '系统管理员' : '普通用户' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <p class="mt-2 text-xs text-muted-foreground">站点级角色在「网站 → 成员」中管理。角色定义：系统管理员 / 站点所有者 / 网站管理员 / 团队成员 / 只读成员。</p>
    </section>
  </div>
</template>
