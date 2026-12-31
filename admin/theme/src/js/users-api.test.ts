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
  bulkActionFromField,
  bulkChange,
  failureMessages,
  matchesFilters,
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

describe('matchesFilters', () => {
  const noFilter = { text: '', status: '', groupId: null }
  const camille = {
    ...user(1, [2]),
    username: 'Camille',
    email: 'c.martin@example.org',
    status: 'admin',
  }

  it('keeps every user without a filter', () => {
    expect(matchesFilters(user(1), noFilter)).toBe(true)
  })

  it.each([
    ['camille', true],
    [' MARTIN ', true],
    ['sacha', false],
  ])('searches "%s" in the name and the email address', (text, expected) => {
    expect(matchesFilters(camille, { ...noFilter, text })).toBe(expected)
  })

  it('requires the status and the group', () => {
    const filters = { ...noFilter, status: 'admin', groupId: 2 }

    expect(matchesFilters(camille, filters)).toBe(true)
    expect(matchesFilters({ ...camille, status: 'normal' }, filters)).toBe(
      false
    )
    expect(matchesFilters({ ...camille, groupIds: [3] }, filters)).toBe(false)
  })
})

describe('bulkActionFromField', () => {
  it.each([
    ['delete', '', { type: 'delete' }],
    ['group_associate', '3', { type: 'group_associate', groupId: 3 }],
    ['group_dissociate', '3', { type: 'group_dissociate', groupId: 3 }],
    ['status', 'admin', { type: 'change', change: { status: 'admin' } }],
    ['level', '8', { type: 'change', change: { level: 8 } }],
    [
      'enabled_high',
      'false',
      { type: 'change', change: { enabledHigh: false } },
    ],
    ['nb_image_page', '50', { type: 'change', change: { nbImagePage: 50 } }],
    ['theme', 'treflez', { type: 'change', change: { theme: 'treflez' } }],
    ['language', 'fr_FR', { type: 'change', change: { language: 'fr_FR' } }],
    ['recent_period', '7', { type: 'change', change: { recentPeriod: 7 } }],
    ['expand', 'true', { type: 'change', change: { expand: true } }],
    [
      'show_nb_comments',
      'true',
      { type: 'change', change: { showNbComments: true } },
    ],
    ['show_nb_hits', 'true', { type: 'change', change: { showNbHits: true } }],
  ])('reads the action %s with the value "%s"', (action, value, expected) => {
    expect(bulkActionFromField(action, value)).toEqual(expected)
  })

  it('ignores an unknown action', () => {
    expect(bulkActionFromField('unknown', '1')).toBeNull()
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
