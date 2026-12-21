/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { type ApiClient, type Failure, forEachItem } from './api-client'

export interface AdminUser {
  id: number
  username: string
  email: string | null
  status: string
  level: number
  groupIds: number[]
  language: string
  theme: string
  nbImagePage: number
  recentPeriod: number
  expand: boolean
  showNbComments: boolean
  showNbHits: boolean
  enabledHigh: boolean
  registrationDate: string | null
  lastVisit: string | null
}

export type UserChange = Partial<
  Omit<AdminUser, 'id' | 'registrationDate' | 'lastVisit'>
> & { password?: string }

export type BulkAction =
  | { type: 'delete' }
  | { type: 'group_associate'; groupId: number }
  | { type: 'group_dissociate'; groupId: number }
  | { type: 'change'; change: UserChange }

/**
 * The change that a bulk action makes to one user, null to delete it.
 */
export function bulkChange(
  action: BulkAction,
  user: AdminUser
): UserChange | null {
  switch (action.type) {
    case 'delete':
      return null
    case 'group_associate':
      return { groupIds: [...new Set([...user.groupIds, action.groupId])] }
    case 'group_dissociate':
      return { groupIds: user.groupIds.filter((id) => id !== action.groupId) }
    case 'change':
      return action.change
  }
}

export class UsersApi {
  constructor(private readonly client: ApiClient) {}

  list(): Promise<AdminUser[]> {
    return this.client.fetchAll<AdminUser>('/admin/users')
  }

  update(userId: number, change: UserChange): Promise<AdminUser> {
    return this.client.request<AdminUser>(
      'PATCH',
      `/admin/users/${userId}`,
      change
    )
  }

  delete(userId: number): Promise<null> {
    return this.client.request<null>('DELETE', `/admin/users/${userId}`)
  }

  apply(
    users: AdminUser[],
    action: BulkAction
  ): Promise<{ succeeded: unknown[]; failed: Failure<AdminUser>[] }> {
    return forEachItem(users, (user) => {
      const change = bulkChange(action, user)

      return change === null
        ? this.delete(user.id)
        : this.update(user.id, change)
    })
  }
}

export function failureMessages(failed: Failure<AdminUser>[]): string[] {
  return failed.map(({ item, error }) => `${item.username}: ${error.message}`)
}
