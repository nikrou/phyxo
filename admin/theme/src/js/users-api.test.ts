/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { describe, expect, it, vi } from 'vitest'
import { ApiClient } from './api-client'
import {
  type AdminUser,
  bulkChange,
  failureMessages,
  UsersApi,
} from './users-api'

function user(id: number, groupIds: number[] = []): AdminUser {
  return {
    id,
    username: `user${id}`,
    email: null,
    status: 'normal',
    level: 0,
    groupIds,
    language: 'en_GB',
    theme: 'treflez',
    nbImagePage: 15,
    recentPeriod: 7,
    expand: false,
    showNbComments: false,
    showNbHits: false,
    enabledHigh: true,
    registrationDate: null,
    lastVisit: null,
  }
}

describe('bulkChange', () => {
  it('adds a group once', () => {
    expect(
      bulkChange({ type: 'group_associate', groupId: 2 }, user(1, [1, 2]))
    ).toEqual({ groupIds: [1, 2] })
    expect(
      bulkChange({ type: 'group_associate', groupId: 3 }, user(1, [1]))
    ).toEqual({ groupIds: [1, 3] })
  })

  it('removes a group', () => {
    expect(
      bulkChange({ type: 'group_dissociate', groupId: 1 }, user(1, [1, 2]))
    ).toEqual({ groupIds: [2] })
  })

  it('applies the same change to every user, or deletes them', () => {
    expect(
      bulkChange({ type: 'change', change: { level: 8 } }, user(1))
    ).toEqual({ level: 8 })
    expect(bulkChange({ type: 'delete' }, user(1))).toBeNull()
  })
})

describe('UsersApi.apply', () => {
  it('patches or deletes each user and reports the failures by username', async () => {
    const fetch = vi.fn<typeof globalThis.fetch>(async (input, init) => {
      if (String(input).endsWith('/2')) {
        return new Response(
          JSON.stringify({ detail: 'The current user cannot be deleted.' }),
          { status: 422 }
        )
      }

      return init?.method === 'DELETE'
        ? new Response(null, { status: 204 })
        : new Response('{}')
    })
    const usersApi = new UsersApi(new ApiClient({ rootUrl: '/', fetch }))

    const { succeeded, failed } = await usersApi.apply([user(1), user(2)], {
      type: 'delete',
    })

    expect(succeeded).toHaveLength(1)
    expect(failureMessages(failed)).toEqual([
      'user2: The current user cannot be deleted.',
    ])
    expect(
      fetch.mock.calls.map(
        ([input, init]) => `${init?.method} ${String(input)}`
      )
    ).toEqual(['DELETE /api/admin/users/1', 'DELETE /api/admin/users/2'])
  })

  it('sends the change of each user', async () => {
    const fetch = vi.fn<typeof globalThis.fetch>(async () => new Response('{}'))
    const usersApi = new UsersApi(new ApiClient({ rootUrl: '/', fetch }))

    await usersApi.apply([user(1, [4])], {
      type: 'group_associate',
      groupId: 5,
    })

    const [input, init] = fetch.mock.calls[0] as [string, RequestInit]
    expect(input).toBe('/api/admin/users/1')
    expect(init.method).toBe('PATCH')
    expect(init.body).toBe('{"groupIds":[4,5]}')
  })
})
