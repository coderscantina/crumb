import { afterEach, describe, expect, it } from 'vitest'

import { useAuth } from '~/composables/useAuth'
import { useProjectAccess } from '~/composables/useProjectAccess'
import { runtimeConfig } from '~/lib/runtime-config'

import { withSetup } from '../support/harness'

const me = (client: App.Data.ClientRefData | null): App.Data.MeData => ({
  user: {
    id: 'u',
    name: 'Bea',
    email: 'bea@example.test',
    locale: 'en',
    role: client ? 'client' : 'member',
    isRoot: false,
    emailVerified: true,
    twoFactorEnabled: false,
    lastLoginAt: null,
    createdAt: '',
    avatarUrl: null,
    pendingEmail: null,
  },
  abilities: ['app.access', 'projects.view', 'projects.manage', 'projects.publish'],
  team: { id: 'team', name: 'Team' },
  teams: [{ id: 'team', name: 'Team' }],
  client,
  brand: runtimeConfig.brand,
  dpaRequired: false,
  upgrade: null,
})

const access = (client: App.Data.ClientRefData | null, rights: App.Enums.ClientRights) => {
  useAuth().me.value = me(client)
  const { result, unmount } = withSetup(() =>
    useProjectAccess({ clientId: 'c1', clientRights: rights })
  )
  const flags = {
    edit: result.canEdit.value,
    publish: result.canPublish.value,
    approve: result.canApprove.value,
  }
  unmount()
  return flags
}

afterEach(() => {
  useAuth().me.value = null
})

describe('useProjectAccess', () => {
  it('lets the agency edit and publish but never approve for the client', () => {
    expect(access(null, 'approve')).toEqual({ edit: true, publish: true, approve: false })
  })

  it('follows the rights of the client a client person belongs to', () => {
    const bakery = { id: 'c1', name: 'Bakery', rights: 'read-only' as const }
    expect(access(bakery, 'read-only')).toEqual({ edit: false, publish: false, approve: false })
    expect(access({ ...bakery, rights: 'approve' }, 'approve')).toEqual({
      edit: false,
      publish: false,
      approve: true,
    })
    expect(access({ ...bakery, rights: 'edit' }, 'edit')).toEqual({
      edit: true,
      publish: true,
      approve: false,
    })
  })

  it('gives a client person nothing on another client project', () => {
    expect(access({ id: 'c2', name: 'Other', rights: 'edit' }, 'edit')).toEqual({
      edit: false,
      publish: false,
      approve: false,
    })
  })
})
