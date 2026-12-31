/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { AlbumsApi, type CachedAlbum } from './albums-api'
import { adminApiClient } from './api-client'
import { type CachedTag, TagsApi } from './tags-api'

export interface CollectionState {
  serverKey: string
  serverId: string
}

interface CollectionOptions<T> extends CollectionState {
  key: string
  load: () => Promise<T[]>
  storage?: Storage
}

const LIFETIME = 3600 * 1000

/**
 * Keeps a collection in the browser until it changes on the server (serverKey) or gets too old.
 */
export class CollectionCache<T> {
  private readonly key: string
  private readonly serverKey: string
  private readonly load: () => Promise<T[]>
  private readonly storage: Storage

  constructor({
    key,
    serverId,
    serverKey,
    load,
    storage = window.localStorage,
  }: CollectionOptions<T>) {
    this.key = `${key}_${serverId}`
    this.serverKey = serverKey
    this.load = load
    this.storage = storage
  }

  async get(): Promise<T[]> {
    const cached = this.read()
    if (cached !== null) {
      return cached
    }

    const data = await this.load()
    this.write(data)

    return data
  }

  clear(): void {
    this.storage.removeItem(this.key)
  }

  private read(): T[] | null {
    try {
      const cache = JSON.parse(this.storage.getItem(this.key) ?? 'null')
      const isFresh =
        cache !== null &&
        cache.key === this.serverKey &&
        Date.now() - cache.timestamp <= LIFETIME

      return isFresh ? cache.data : null
    } catch {
      return null
    }
  }

  private write(data: T[]): void {
    try {
      this.storage.setItem(
        this.key,
        JSON.stringify({ timestamp: Date.now(), key: this.serverKey, data })
      )
    } catch {
      // storage full: the next page loads the collection again
    }
  }
}

export function albumsCache(
  state: CollectionState
): CollectionCache<CachedAlbum> {
  return new CollectionCache({
    ...state,
    key: 'categoriesAdminList',
    load: () => new AlbumsApi(adminApiClient()).listForCache(),
  })
}

export function tagsCache(state: CollectionState): CollectionCache<CachedTag> {
  return new CollectionCache({
    ...state,
    key: 'tagsAdminList',
    load: () => new TagsApi(adminApiClient()).listForCache(),
  })
}

export function groupsCache(
  state: CollectionState
): CollectionCache<{ id: number; name: string }> {
  return new CollectionCache({
    ...state,
    key: 'groupsAdminList',
    load: async () =>
      (
        await adminApiClient().fetchAll<{ id: number; name: string }>(
          '/admin/groups'
        )
      ).map(({ id, name }) => ({ id, name })),
  })
}

export function usersCache(
  state: CollectionState
): CollectionCache<{ id: number; username: string }> {
  return new CollectionCache({
    ...state,
    key: 'usersAdminList',
    load: async () =>
      (
        await adminApiClient().fetchAll<{ id: number; username: string }>(
          '/admin/users'
        )
      ).map(({ id, username }) => ({ id, username })),
  })
}
