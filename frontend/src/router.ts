import { createRouter, createWebHistory } from 'vue-router'

const Shell = () => import('./layouts/Shell.vue')

export const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/login', component: () => import('./views/LoginView.vue') },
    {
      path: '/',
      component: Shell,
      children: [
        { path: '', component: () => import('./views/DashboardView.vue') },
        { path: 'sites', component: () => import('./views/SitesView.vue') },
        { path: 'sites/:id', component: () => import('./views/OverviewView.vue') },
        { path: 'sites/:id/gsc', component: () => import('./views/GscView.vue') },
        { path: 'sites/:id/crawl', component: () => import('./views/CrawlView.vue') },
        { path: 'sites/:id/issues', component: () => import('./views/IssuesView.vue') },
        { path: 'sites/:id/keywords', component: () => import('./views/KeywordsView.vue') },
        { path: 'sites/:id/tasks', component: () => import('./views/TasksView.vue') },
        { path: 'sites/:id/traces/:traceId', component: () => import('./views/TraceView.vue') },
        { path: 'sites/:id/content', component: () => import('./views/ContentView.vue') },
        { path: 'sites/:id/integrations', component: () => import('./views/WordPressView.vue') },
        { path: 'sites/:id/competitors', component: () => import('./views/CompetitorsView.vue') },
        { path: 'sites/:id/backlinks', component: () => import('./views/BacklinksView.vue') },
        { path: 'sites/:id/pagespeed', component: () => import('./views/PageSpeedView.vue') },
        { path: 'sites/:id/ga4', component: () => import('./views/Ga4View.vue') },
        { path: 'sites/:id/serp', component: () => import('./views/SerpView.vue') },
        { path: 'sites/:id/effects', component: () => import('./views/EffectsView.vue') },
        { path: 'sites/:id/reports', component: () => import('./views/ReportsView.vue') },
        { path: 'sites/:id/strategy', component: () => import('./views/StrategyView.vue') },
        { path: 'ai', component: () => import('./views/AiView.vue') },
        { path: 'settings', component: () => import('./views/SettingsView.vue') },
      ],
    },
  ],
})

router.beforeEach((to) => {
  if (to.path !== '/login' && !localStorage.getItem('aiseo_token')) return '/login'
})
