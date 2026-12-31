/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { CollectionCache } from './collection-cache'

class MemoryStorage implements Storage {
  private readonly items = new Map<string, string>()

  get length(): number {
    return this.items.size
  }

  clear(): void {
    this.items.clear()
  }

  getItem(key: string): string | null {
    return this.items.get(key) ?? null
  }

  key(index: number): string | null {
    return [...this.items.keys()][index] ?? null
  }

  removeItem(key: string): void {
    this.items.delete(key)
  }

  setItem(key: string, value: string): void {
    this.items.set(key, value)
  }
}

describe('CollectionCache', () => {
  let storage: Storage
  const load = vi.fn(async () => [{ id: 1 }])
  const cache = (serverKey = 'v1') =>
    new CollectionCache({
      key: 'albums',
      serverId: 'gallery',
      serverKey,
      load,
      storage,
    })

  beforeEach(() => {
    storage = new MemoryStorage()
    load.mockClear()
    vi.useFakeTimers()
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it('loads the collection only once', async () => {
    await expect(cache().get()).resolves.toEqual([{ id: 1 }])
    await expect(cache().get()).resolves.toEqual([{ id: 1 }])

    expect(load).toHaveBeenCalledTimes(1)
  })

  it('loads the collection again when it changed on the server', async () => {
    await cache('v1').get()
    await cache('v2').get()

    expect(load).toHaveBeenCalledTimes(2)
  })

  it('loads the collection again after one hour', async () => {
    await cache().get()
    vi.advanceTimersByTime(3600 * 1000 + 1)
    await cache().get()

    expect(load).toHaveBeenCalledTimes(2)
  })

  it('loads the collection again when it was cleared or is unreadable', async () => {
    await cache().get()
    cache().clear()
    await cache().get()
    storage.setItem('albums_gallery', '{')
    await cache().get()

    expect(load).toHaveBeenCalledTimes(3)
  })

  it('gives the collection even if the storage is full', async () => {
    vi.spyOn(storage, 'setItem').mockImplementation(() => {
      throw new Error('QuotaExceededError')
    })

    await expect(cache().get()).resolves.toEqual([{ id: 1 }])
  })
})
