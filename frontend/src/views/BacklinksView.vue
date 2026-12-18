<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api, errorMessage } from '../api'

const route = useRoute()
const data = ref<any>({ total: 0, domains: [], links: [], note: '' })
const message = ref('')

onMounted(async () => {
  try { data.value = (await api.get(`/sites/${route.params.id}/backlinks`)).data.data }
  catch (err) { message.value = errorMessage(err) }
})
</script>

<template>
  <div>
    <h1 class="text-2xl font-semibold">外链</h1>
    <p class="mt-1 text-sm text-muted-foreground">{{ data.note }}</p>
    <p v-if="message" class="mt-2 text-sm text-destructive">{{ message }}</p>

    <section class="mt-4 rounded-xl border border-border bg-card p-4">
      <div class="text-sm">共发现 {{ data.total }} 个出站链接，来自 {{ data.domains.length }} 个域名。</div>
      <div class="mt-3 overflow-auto">
        <table class="w-full text-sm">
          <thead class="bg-muted text-left"><tr><th class="p-2">目标域名</th><th class="p-2">链接数</th></tr></thead>
          <tbody>
            <tr v-for="row in data.domains" :key="row.domain" class="border-t border-border">
              <td class="p-2">{{ row.domain }}</td>
              <td class="p-2">{{ row.count }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-if="!data.domains.length" class="mt-3 text-sm text-muted-foreground">还没有外链数据。先执行一次站点扫描。</p>
    </section>

    <section class="mt-4 rounded-xl border border-border bg-card p-4">
      <h2 class="font-medium">链接明细</h2>
      <div class="mt-3 overflow-auto">
        <table class="w-full text-sm">
          <thead class="bg-muted text-left"><tr><th class="p-2">来源页面</th><th class="p-2">目标链接</th></tr></thead>
          <tbody>
            <tr v-for="(row, index) in data.links" :key="index" class="border-t border-border">
              <td class="p-2 break-all">{{ row.from }}</td>
              <td class="p-2 break-all"><a class="text-primary underline" :href="row.to" target="_blank" rel="noopener">{{ row.to }}</a></td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-if="!data.links.length" class="mt-3 text-sm text-muted-foreground">暂无明细。</p>
    </section>
  </div>
</template>
