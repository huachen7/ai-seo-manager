<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api, errorMessage } from '../api'
import { useSession } from '../stores/session'

const route = useRoute()
const session = useSession()
const competitors = ref<any[]>([])
const own = ref<any>({})
const message = ref('')
const form = reactive({ url: '', label: '' })
const base = `/sites/${route.params.id}/competitors`

async function load() {
  const { data } = await api.get(base)
  competitors.value = data.data.competitors
  own.value = data.data.own
}
onMounted(load)

async function add() {
  message.value = ''
  try {
    await api.post(base, form)
    form.url = ''; form.label = ''
    await load()
  } catch (err) { message.value = errorMessage(err) }
}
async function refresh(item: any) {
  message.value = ''
  try { await api.post(`${base}/${item.id}/refresh`); await load() }
  catch (err) { message.value = errorMessage(err) }
}
async function remove(item: any) {
  message.value = ''
  try { await api.delete(`${base}/${item.id}`); await load() }
  catch (err) { message.value = errorMessage(err) }
}
</script>

<template>
  <div>
    <h1 class="text-2xl font-semibold">竞品</h1>
    <p class="mt-1 text-sm text-muted-foreground">添加竞品页面后实时抓取标题、描述、H1、字数与 Schema，并于本站已扫描页面做对照。</p>
    <p v-if="message" class="mt-2 text-sm text-destructive">{{ message }}</p>

    <section class="mt-4 rounded-xl border border-border bg-card p-4">
      <h2 class="font-medium">本站基线</h2>
      <div class="mt-2 grid grid-cols-2 gap-2 text-sm md:grid-cols-4">
        <div>已扫描页面：{{ own.pages ?? 0 }}</div>
        <div>有 Title：{{ own.with_title ?? 0 }}</div>
        <div>有 Description：{{ own.with_description ?? 0 }}</div>
        <div>有 Schema：{{ own.with_schema ?? 0 }}</div>
      </div>
    </section>

    <section v-if="session.canApprove" class="mt-4 rounded-xl border border-border bg-card p-4">
      <h2 class="font-medium">添加竞品</h2>
      <form class="mt-2 flex flex-wrap gap-2" @submit.prevent="add">
        <input v-model="form.url" class="min-w-[260px] flex-1 rounded border border-input bg-card px-3 py-2 text-sm" placeholder="https://competitor.com/page" required />
        <input v-model="form.label" class="rounded border border-input bg-card px-3 py-2 text-sm" placeholder="名称（可选）" />
        <button class="rounded bg-primary px-3 py-2 text-sm text-primary-foreground">抓取</button>
      </form>
    </section>

    <section class="mt-4 space-y-3">
      <article v-for="item in competitors" :key="item.id" class="rounded-xl border border-border bg-card p-4 text-sm">
        <div class="flex flex-wrap items-center gap-2">
          <span class="font-medium">{{ item.label }}</span>
          <a class="text-primary underline" :href="item.url" target="_blank" rel="noopener">{{ item.url }}</a>
          <span class="text-xs text-muted-foreground">字数 {{ item.word_count }} · Schema {{ item.has_schema ? '有' : '无' }}</span>
          <div class="ml-auto flex gap-2" v-if="session.canApprove">
            <button class="rounded border border-border px-2 py-1 text-xs" @click="refresh(item)">重新抓取</button>
            <button class="rounded border border-destructive px-2 py-1 text-xs text-destructive" @click="remove(item)">删除</button>
          </div>
        </div>
        <div class="mt-2">Title：{{ item.title || '无' }}</div>
        <div>Description：{{ item.meta_description || '无' }}</div>
        <div>H1：{{ (item.h1 || []).join(' / ') || '无' }}</div>
      </article>
      <p v-if="!competitors.length" class="text-sm text-muted-foreground">还没有竞品。</p>
    </section>
  </div>
</template>
