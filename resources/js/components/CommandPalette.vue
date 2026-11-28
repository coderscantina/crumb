<script setup lang="ts">
import Icon from '~/components/Icon.vue'
import {
  CommandDialog,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
  CommandShortcut,
} from '~/components/ui/command'
import { useAuth } from '~/composables/useAuth'
import { useColorMode } from '~/composables/useColorMode'
import { useCommandPalette } from '~/composables/useCommandPalette'
import { useScope } from '~/composables/useScope'
import { useShortcut, useShortcutHelp } from '~/composables/useShortcuts'
import { useSidebar } from '~/composables/useSidebar'
import {
  filterNavigationGroups,
  filterNavigationItems,
  navigationIcon,
  navigationItems,
  projectNavigation,
  settingsNavigation,
  type NavigationItem,
} from '~/lib/access-control'
import { appConfig } from '~/lib/app-config'
import { useI18n } from '~/plugins/i18n'

const { t } = useI18n()
const auth = useAuth()
const router = useRouter()
const palette = useCommandPalette()
const sidebar = useSidebar()
const scope = useScope()
const { isDark, setMode } = useColorMode()
const shortcutHelp = useShortcutHelp()

// The same filters the sidebar uses, so the palette never offers a page the
// user would only be bounced off. Unlike the sidebar it lists every place at
// once: the open project's sections, every project, the team's pages and
// the settings.
const context = computed(() => ({ me: auth.me.value }))
const items = computed(() => filterNavigationItems(navigationItems, context.value))
const settingsItems = computed(() =>
  filterNavigationGroups(settingsNavigation, context.value).flatMap((group) => group.items)
)
const sectionItems = computed(() =>
  scope.projectId.value
    ? filterNavigationGroups(projectNavigation(scope.projectId.value), context.value).flatMap(
        (group) => group.items
      )
    : []
)
const otherProjects = computed(() =>
  scope.projects.value.filter((project) => project.id !== scope.projectId.value)
)

const open = (item: NavigationItem) => router.push({ name: item.routeName, params: item.params })

interface Command {
  id: string
  label: string
  icon: string
  run: () => void
}

const commands = computed<Command[]>(() => {
  const list: Command[] = []

  if (scope.canCreateProject.value && scope.clients.value.length > 0) {
    list.push({
      id: 'create-project',
      label: t('projects.create'),
      icon: 'lucide:plus',
      run: () => (scope.creating.value = 'project'),
    })
  }

  if (scope.canCreateClient.value) {
    list.push({
      id: 'create-client',
      label: t('clients.create'),
      icon: 'lucide:plus',
      run: () => (scope.creating.value = 'client'),
    })
  }

  list.push({
    id: 'theme',
    label: isDark.value ? t('commandPalette.actions.light') : t('commandPalette.actions.dark'),
    icon: isDark.value ? 'lucide:sun' : 'lucide:moon',
    run: () => setMode(isDark.value ? 'light' : 'dark'),
  })

  if (sidebar.collapsible) {
    list.push({
      id: 'sidebar',
      label: t('shortcuts.toggleSidebar'),
      icon: 'lucide:panel-left',
      run: () => sidebar.toggle(),
    })
  }

  if (appConfig.features.shortcutsHelp) {
    list.push({
      id: 'shortcuts',
      label: t('shortcuts.title'),
      icon: 'lucide:keyboard',
      run: () => shortcutHelp.show(),
    })
  }

  list.push({
    id: 'logout',
    label: t('auth.logout'),
    icon: 'lucide:log-out',
    run: () => {
      void auth.logout().then(() => router.push({ name: 'login' }))
    },
  })

  return list
})

// allowInInput/allowInOverlay: the palette is a text field over a dialog, and
// the same key has to close it again from inside.
useShortcut({
  keys: 'mod+k',
  description: () => t('commandPalette.open'),
  allowInInput: true,
  allowInOverlay: true,
  enabled: () => appConfig.features.commandPalette && auth.isAuthenticated.value,
  handler: () => palette.toggle(),
})

const run = (action: () => void) => {
  palette.close()
  action()
}
</script>

<template>
  <CommandDialog
    v-if="appConfig.features.commandPalette"
    v-model:open="palette.isOpen.value"
  >
    <CommandInput :placeholder="t('commandPalette.placeholder')" />
    <CommandList>
      <CommandEmpty>{{ t('commandPalette.empty') }}</CommandEmpty>
      <CommandGroup
        v-if="sectionItems.length > 0"
        :heading="scope.project.value?.name ?? t('commandPalette.project')"
      >
        <CommandItem
          v-for="item in sectionItems"
          :key="item.routeName"
          :value="`${t(item.labelKey)} ${item.routeName}`"
          @select="run(() => open(item))"
        >
          <Icon :name="navigationIcon(item.icon)" />
          {{ t(item.labelKey) }}
        </CommandItem>
      </CommandGroup>
      <CommandGroup
        v-if="otherProjects.length > 0"
        :heading="t('commandPalette.projects')"
      >
        <CommandItem
          v-for="project in otherProjects"
          :key="project.id"
          :value="`project ${project.id}`"
          @select="run(() => scope.selectProject(project.id))"
        >
          <Icon name="lucide:panel-bottom" />
          <span class="min-w-0 truncate">{{ project.name }}</span>
          <span class="ml-auto min-w-0 shrink truncate pl-3 text-sm text-muted">
            {{ [project.clientName, project.domains[0]].filter(Boolean).join(' · ') }}
          </span>
        </CommandItem>
      </CommandGroup>
      <CommandGroup :heading="t('commandPalette.navigation')">
        <CommandItem
          v-for="item in items"
          :key="item.routeName"
          :value="`${t(item.labelKey)} ${item.routeName}`"
          @select="run(() => open(item))"
        >
          <Icon :name="navigationIcon(item.icon)" />
          {{ t(item.labelKey) }}
        </CommandItem>
      </CommandGroup>
      <CommandGroup :heading="t('commandPalette.settings')">
        <CommandItem
          v-for="item in settingsItems"
          :key="item.routeName"
          :value="`${t(item.labelKey)} ${item.routeName}`"
          @select="run(() => open(item))"
        >
          <Icon :name="navigationIcon(item.icon)" />
          {{ t(item.labelKey) }}
        </CommandItem>
      </CommandGroup>
      <CommandGroup :heading="t('commandPalette.actions.heading')">
        <CommandItem
          v-for="command in commands"
          :key="command.id"
          :value="command.label"
          @select="run(command.run)"
        >
          <Icon :name="command.icon" />
          {{ command.label }}
          <CommandShortcut v-if="command.id === 'sidebar'">⌘B</CommandShortcut>
        </CommandItem>
      </CommandGroup>
    </CommandList>
  </CommandDialog>
</template>
