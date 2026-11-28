import { defineConfig } from 'vitepress'

export default defineConfig({
  title: 'crumb app',
  description: 'The crumb control plane: kit, Laravel and Vue with a reactive data layer.',
  cleanUrls: true,
  // localhost links are instructions, not links to check.
  // ../ links point into crumb's own docs, outside this site.
  ignoreDeadLinks: [/^https?:\/\/localhost/, /^\.\.\//],
  // docs/kit/generated is written by `php artisan docs:commands` before every
  // dev and build run, and is not a page of its own.
  srcExclude: ['generated/**'],
  themeConfig: {
    nav: [
      { text: 'Architecture', link: '/architecture' },
      { text: 'Adding a feature', link: '/adding-a-feature' },
      { text: 'App shell', link: '/app-shell' },
      { text: 'AI', link: '/ai' },
      { text: 'Release', link: '/release' },
    ],
    sidebar: [
      {
        text: 'App',
        items: [
          { text: 'Overview', link: '/' },
          { text: 'Conventions', link: '/conventions' },
          { text: 'Architecture', link: '/architecture' },
          { text: 'Adding a feature', link: '/adding-a-feature' },
          { text: 'App shell', link: '/app-shell' },
          { text: 'AI', link: '/ai' },
          { text: 'People and account', link: '/account' },
          { text: 'Lists and filters', link: '/lists' },
          { text: 'Presence', link: '/presence' },
          { text: 'Notifications', link: '/notifications' },
          { text: 'History and files', link: '/records' },
          { text: 'Tokens, MCP and webhooks', link: '/machine-access' },
          { text: 'Runtime contract', link: '/runtime-contract' },
          { text: 'Release procedure', link: '/release' },
          { text: 'Known limitations', link: '/limitations' },
        ],
      },
    ],
    outline: [2, 3],
  },
})
