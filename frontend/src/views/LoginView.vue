<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, errorMessage } from '../api'

const router = useRouter()
const email = ref('superadmin@preview.local')
const password = ref('Preview123!')
const error = ref('')

async function submit() {
  error.value = ''
  try {
    const { data } = await api.post('/auth/login', { email: email.value, password: password.value })
    localStorage.setItem('aiseo_token', data.data.token)
    router.push('/')
  } catch (err) {
    error.value = errorMessage(err)
  }
}
</script>

<template>
  <div class="min-h-screen grid place-items-center px-4 bg-paper">
    <form class="w-full max-w-md rounded-2xl bg-white border border-line p-6 shadow-sm" @submit.prevent="submit">
      <div class="text-xs tracking-[0.18em] text-moss">AI SEO MANAGER</div>
      <h1 class="text-2xl font-semibold mt-2">登录 AI SEO Manager</h1>
      <p class="text-sm text-stone-600 mt-2">系统管理员账号：<span class="font-mono">superadmin@preview.local</span>，首次密码 <span class="font-mono">Preview123!</span>，请在正式环境立即修改。</p>
      <label class="block mt-5 text-sm">邮箱</label>
      <input v-model="email" class="mt-1 w-full rounded border border-line px-3 py-2" />
      <label class="block mt-3 text-sm">密码</label>
      <input v-model="password" type="password" class="mt-1 w-full rounded border border-line px-3 py-2" />
      <p v-if="error" class="mt-3 text-sm text-destructive">{{ error }}</p>
      <button class="mt-5 w-full rounded bg-primary text-primary-foreground py-2">进入</button>
    </form>
  </div>
</template>
