import { defineStore } from 'pinia'
import { api } from '../api'

export type SiteLink = {
  id: number
  name: string
  role: string | null
  gsc_status: string
  gsc_demo: boolean
  is_fixture: boolean
}

export const useSession = defineStore('session', {
  state: () => ({
    user: null as null | { id: number; name: string; email: string; system_role: string },
    demo: { gsc: true, ai: true },
    sites: [] as SiteLink[],
    siteId: Number(localStorage.getItem('aiseo_site') || 0),
  }),
  getters: {
    isAdmin: (s) => s.user?.system_role === 'super_admin',
    current: (s) => s.sites.find((site) => site.id === s.siteId) || s.sites[0] || null,
    role: (s) => {
      const site = s.sites.find((item) => item.id === s.siteId) || s.sites[0]
      return site?.role || (s.user?.system_role === 'super_admin' ? 'super_admin' : 'readonly')
    },
    canOperate(): boolean {
      return ['super_admin', 'owner', 'site_admin', 'member'].includes(this.role)
    },
    canApprove(): boolean {
      return ['super_admin', 'owner', 'site_admin'].includes(this.role)
    },
  },
  actions: {
    async load() {
      const { data } = await api.get('/auth/me')
      this.user = data.data.user
      this.demo = data.data.demo
      this.sites = data.data.sites
      if (!this.sites.some((site) => site.id === this.siteId) && this.sites[0]) {
        this.choose(this.sites[0].id)
      }
    },
    choose(id: number) {
      this.siteId = id
      localStorage.setItem('aiseo_site', String(id))
    },
  },
})
