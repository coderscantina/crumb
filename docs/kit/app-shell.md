# App shell

The shell is what a user sees before your feature does: a sidebar, a top bar,
a command palette and the auth pages. It is built to be re-shaped from one
file, so a derived app rebrands without forking a component.

## The layout

The frame holds the sidebar on the left and the top bar above the page. The
page is the canvas: one rounded panel inset into the frame, 10px from its
right and bottom edges, with no border between it and the sidebar. From `lg`
up the frame stays put and the canvas scrolls inside itself, so its corners
never leave the screen; below `lg` the window scrolls and the canvas runs to
the edges under a sticky top bar.

- **Sidebar.** The brand with the collapse button, the jump field that opens
  the command palette, then the navigation of the place the user is in (see
  [Places](#places)) and the Settings entry pinned under it. Group headings
  are sentence case. The current page is the strongest text on a tint
  (`nav-active`): black in light mode, white in dark. Hover only tints the
  row. The collapsed rail keeps the brand mark, the jump field as an icon and
  the expand button at the bottom.
- **Top bar.** The scope in three steps, Team / Client / Project, the way back
  up from a page below another page, the notification bell and the account
  menu. A narrow bar shows only the project step. A phone adds the brand and a
  search button, because it has no sidebar.
- **Content width.** The page and its title row run the full width of the
  canvas, inside the gutter; there is no centred max width. A `data-bleed`
  page drops the gutter too. Forms keep their own field widths.
- **Page title row.** The first row of the canvas: the page title, a bullet and
  its description, and the page's actions at the right end, with a hairline
  below. From `sm` up it is one row: the description truncates before it would
  wrap, so keep it to one short sentence. Actions that do not fit beside the
  title move to rows of their own, right aligned, at any width. The shell renders it from
  `usePageMeta`, so a page never renders its own `<h1>`, and a settings page
  passes its description there like any other.

`docs/kit/design-tokens.md` has the tones, fills and geometry the layout is drawn
with.

That file is `resources/js/lib/app-config.ts`.

## Places

The shell is in one of three places, and the route decides which
(`meta.area`, inherited from the parent record). The sidebar, the phone
drawer and the tab bar show the navigation of that place; `useNavigation()`
returns it, with `back` as the way out.

| Place     | Routes                                                       | Navigation                                                 | Way out                                         |
| --------- | ------------------------------------------------------------ | ---------------------------------------------------------- | ----------------------------------------------- |
| The team  | `/`, `/projects`, `/clients`, `/consent`, generated features | `navigationItems`, grouped by `appConfig.sidebar.sections` | none                                            |
| A project | `/projects/:id` and `/projects/:id/<section>`                | `projectSections` in `lib/project-sections.ts`             | Projects                                        |
| Settings  | `/settings/*`                                                | `settingsNavigation` in `lib/access-control.ts`            | Back to the app, to the page the user came from |

### The scope selector

`components/app/AppScopeSelector.vue`, on `composables/useScope.ts`. Three
steps, Team / Client / Project, each a searchable list
(`components/app/AppScopeStep.vue`): type to filter, arrows to move, Enter to
go, Escape to close. A step with nothing chosen reads as a muted prompt.

- **Team** shows the team's initial on the accent and opens only when the
  person has more than one team.
- **Client** lists the team's clients, "All clients" once one is chosen, and
  "Add client" where the person may. A client's person sees their client as a
  plain label.
- **Project** lists recent projects (this browser, per team), then every
  project under its client, or only the chosen client's projects, and "New
  project" where the person may. A client's person gets their own client's
  projects, because that is all `projects.list` answers them.

Below 36rem of bar only the project step shows.

A list draws at most 60 rows (`capScopeTree` in `lib/scope.ts` for the
project step) and says how many clients that leaves out; typing reaches all
of them. With 400 clients and 1,200 projects, drawing every row took 841 ms to
open and the capped list 113 ms (one run each, Chromium on an M1 Pro).

The URL holds the selection, so the selector only navigates: a project is
`/projects/:id/...`, a client is `/projects?client=<id>`. The team is the one
the session is open in (`current_team_id`); choosing another team switches it
on the server and reloads the app. Choosing a project while one is open keeps
the section.

### Adding a project section

One entry in `resources/js/lib/project-sections.ts`:

```ts
{
  name: 'scripts',                 // /projects/:id/scripts, route name project-scripts
  icon: 'lucide:file-code-2',
  group: 'banner',                 // optional: the sidebar heading it sits under
  abilities: 'scripts.view',       // optional: on top of projects.view
  component: () => import('~/components/scripts/ScriptsPanel.vue'),
},
```

and its label at `projects.sections.<name>` in `i18n/en.json` and `de.json`.
The router, the route guard, the sidebar, the phone drawer and the command
palette all read that list. The component gets the loaded project as its
`project` prop (`App.Data.ProjectData`); `pages/projects/Layout.vue` loads it
once, shows the loading and not-found states, and sets the page title to the
section's label. A new sidebar heading is a new `ProjectSectionGroup` plus
`projects.groups.<group>`.

### Adding a settings page

A child route under `/settings` in `router/index.ts`, an item in
`settingsNavigation` and its entry in `routeAccessRequirements`. `meta.narrow`
keeps a form page at column width; a table page leaves it out.

## The one file

```ts
export const appConfig = defineAppConfig({
  brand: {
    name: 'Kit',
    shortName: 'K',
    icon: 'lucide:box',
    homeRouteName: 'dashboard',
  },
  sidebar: {
    sections: [{ items: ['dashboard', 'projects', 'clients', 'consent', 'assistant'] }],
    overflowSection: 0,
    collapsible: true,
    defaultCollapsed: false,
    resizable: true,
    width: { default: 248, min: 208, max: 360 },
  },
  mobile: {
    tabBarItems: 4,
  },
  features: {
    commandPalette: true,
    shortcutsHelp: true,
    colorModeToggle: true,
    localeSwitch: true,
    breadcrumbs: true,
    pageSearchShortcut: true,
  },
  density: 'comfortable',
  defaultColorMode: 'system',
  titleTemplate: (title) => `${title} · Kit`,
})
```

`defineAppConfig` is identity with a type annotation, so a typo is a build
error rather than a shell that quietly loses its sidebar.

### Brand

`brand.icon` takes any Iconify name. For a real logo, import an SVG as a
component and pass it as `brand.logo`; it wins over the icon, and it is used in
the sidebar, on the auth pages and nowhere else.

```ts
import Logo from '~/assets/logo.svg?component'

brand: { name: 'Acme', logo: Logo, icon: 'lucide:box', homeRouteName: 'dashboard' }
```

### Sidebar sections

Sections **group** navigation, they do not define it. What exists and who may
see it stays in `lib/access-control.ts`, which is what `make:feature` appends
to at the `// kit:nav` marker.

That split is deliberate: a route name that appears in no section falls into
`overflowSection`, so a generated feature shows up in the sidebar on its own.
Reordering a section is a config edit; adding a page is not.

A group whose items are all filtered out by access control disappears, heading
included.

The account pages, people, webhooks, translations and scanners are not team
navigation. They live in `settingsNavigation` in the same file and form the
settings area under `/settings`, reached from the Settings entry pinned under
the sidebar, the account menu, the phone drawer and the command palette. A
product's sidebar is for the product; where you change your password or
invite a colleague is one click away on every page and never competes with a
feature for the eye. The paths these pages had before (`/account/*`, `/users`,
`/webhooks`, `/translations`, `/scanners`) redirect.

### Phone navigation

Below `lg` the sidebar is gone and a bottom tab bar takes its place: the first
`mobile.tabBarItems` items of the current place as thumb-reach tabs, then a
Menu tab that opens the drawer with the whole navigation of that place, the
way out of it, Settings and sign-out. The top bar keeps the brand, the scope
selector, a search button, the bell and the account menu.

The tab bar pads itself with `env(safe-area-inset-bottom)` and `<main>` pads
its bottom by the tab bar's height, so nothing ends up under the home
indicator. The top bar does the same at the top with `pt-safe`.

### Feature toggles

Each flag removes an affordance and everything attached to it: turning
`commandPalette` off drops the palette, its jump field and the `⌘K`
binding, so nothing is left pointing at a dialog that will not open.

### Density

`density` sets `data-density` on `<html>`, which moves the geometry tokens in
`assets/css/app.css`: top bar height, canvas inset and padding, the title row,
nav and table row heights. Type, colour and radius do not change with it.
`compact` trims roughly 20%.

### Default colour mode

`defaultColorMode` only applies before the visitor has chosen; after that
`localStorage` wins. If you change it away from `system`, also change the
inline script in `resources/views/app.blade.php`. That script runs before any
JavaScript module exists, and without the matching change every cold load
flashes the wrong theme.

## What a page gets

### Title, description and breadcrumbs

```vue
<script setup lang="ts">
import { usePageMeta } from '~/composables/usePageMeta'

usePageMeta(() => ({
  title: post.value?.title ?? t('posts.loading'),
  description: t('posts.description'),
  breadcrumbs: [{ label: t('nav.posts'), to: { name: 'posts' } }, { label: post.value.title }],
}))
</script>
```

The title and description fill the page title row; pass a getter when either
depends on loaded data. A page that sets no title gets its navigation item's
label, which is what a generated page relies on. `breadcrumbs` is only for a
page below another page ("Translations / Magyar"): the top bar shows the
trail from two crumbs up, and nothing otherwise, because the scope selector
and the sidebar already say where a page is. The document title comes from
the same place, through `titleTemplate`; `tabTitle` overrides it when the
browser tab should say more than the header (a project section adds the
project's name).

One page owns the title row at a time. A page that unmounts after its successor
has mounted does not blank the new title.

### Page actions

```vue
<PageActions>
  <Button variant="accent" @click="create">New post</Button>
</PageActions>
```

Teleports into the right end of the page title row. A page is rendered by
`<RouterView>`, so it has no layout slot to fill; this is the seam. The
teleport is deferred, because the title row is patched into the DOM in the
same pass as the page. A page test that mounts the page without the shell
needs an `#app-page-actions` element in the document, or Vue warns and drops
the actions.

### Keyboard shortcuts

```ts
useShortcut({
  keys: 'mod+s',
  scope: 'editor',
  description: () => t('editor.save'),
  handler: save,
})
```

Scope is component lifetime: while the editor is mounted its `mod+s` shadows
any global binding, and unmounting releases the key. `mod` is Cmd on macOS and
Ctrl elsewhere. Every binding shows up in the `?` overlay automatically, so the
help is generated rather than maintained.

Shortcuts do not fire while focus is in a text field or inside a dialog unless
you pass `allowInInput` / `allowInOverlay`.

The command palette lists the open project's sections, the projects (the five
opened last, then up to 20 that the term finds by name, client or domain, in
`components/CommandPaletteProjects.vue`), the team's pages, the settings pages
and the commands, "New project" and "Add client" included.

The shell binds `mod+b` (sidebar), `mod+k` (palette), `?` (help) and `/`
(page search). `/` focuses the first `[data-shortcut-search]` or
`input[type="search"]` in `<main>`, so a page opts in by marking its field:

```vue
<Input data-shortcut-search type="search" v-model="term" />
```

### Full-bleed pages

The canvas pads the page under its title row. A page that needs the whole
width marks its root instead of nesting in a second layout component:

```vue
<template>
  <div data-bleed>…</div>
</template>
```

The padding is removed by `[data-page-body]:has(> [data-bleed])` in `app.css`.

## Accessibility the shell already handles

- A skip link, first in the tab order.
- `<main id="main-content" tabindex="-1">`, focused after every route change,
  with the new page title announced in a live region.
- `aria-current="page"` on the active nav item, from `RouterLink`.
- Two focus treatments, both in `--ring`: a flush 1px ring on a field, a 2px
  offset outline on every other focusable element. In dark mode the ring is `blue-400`, which clears 4.5:1 on the
  darkest surface; `blue-500` does not.
- Everything that animates collapses under `prefers-reduced-motion: reduce`.
  Opacity fades stay, because losing them makes overlays snap harder than the
  motion they replace.

## Installing to the home screen

The app is a PWA in production builds: `vite-plugin-pwa` emits the manifest
and a service worker under `/build/`, and `resources/views/app.blade.php`
links the manifest when the file exists. In development the plugin is off;
`VITE_PWA=1 bun run dev` turns it on to test the install flow.

What ships:

- `public/icons/icon.svg`, `icon-192.png`, `icon-512.png` and
  `icon-maskable-512.png`, plus `public/apple-touch-icon.png`. Replace them
  with your mark; the maskable one needs its glyph inside the centre 80%.
- Manifest shortcuts for Users and Account, the long-press targets on the
  home-screen icon. Edit them in `vite.config.ts` when your features change.
- `theme-color` for light and dark, `viewport-fit=cover`, and the iOS tags for
  a translucent status bar the shell paints under.

The service worker precaches the hashed assets only. API responses are never
cached: a stale answer is worse than no answer. When a new worker is waiting
the shell shows the same reload toast the `X-App-Version` header triggers, so
one deploy is one toast.

"Install app" in the account menu prompts where the browser can
(`beforeinstallprompt`) and, on iOS Safari, shows the three Share-sheet steps
instead. It disappears once the app runs standalone. See
`composables/useInstallPrompt.ts`.

## Auth pages

`layouts/UnauthenticatedLayout.vue` is a two-column split: a brand panel that
disappears below `lg`, and the form. All the brand-panel copy lives under
`auth.marketing.*` in `i18n/en.json`, so rewriting it is a message edit. A
route with `meta.wide` (the DPA step) gets a column wide enough to read a text
in.

Each page is `components/app/AuthPanel.vue` plus a form. The panel takes a
title, an optional description and a `footer` slot for the cross-link.

## What is not here

- **View transitions.** Tried and reverted; the router comment says so. Do not
  reintroduce them without reading that first.
- **Social login and magic links.** crumb removed social login; no backend
  endpoint exists, so no button points at one.
