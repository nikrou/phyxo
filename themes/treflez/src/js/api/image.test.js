/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { afterEach, describe, expect, it, vi } from 'vitest'
import { rateImage, searchTags, setImageTags, setPrivacyLevel } from './image'

function stubFetch(body, status = 200) {
  const fetch = vi
    .fn()
    .mockResolvedValue(
      new Response(body === null ? null : JSON.stringify(body), { status })
    )
  vi.stubGlobal('fetch', fetch)

  return fetch
}

describe('image API', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('rates an image with the Phyxo header', async () => {
    const fetch = stubFetch({ score: 3.5, count: 2 })

    expect(await rateImage('/phyxo/', 12, '4')).toEqual({
      score: 3.5,
      count: 2,
    })

    const [url, options] = fetch.mock.calls[0]
    expect(url).toBe('/phyxo/api/images/12/rating')
    expect(options.method).toBe('PUT')
    expect(options.credentials).toBe('same-origin')
    expect(options.headers['X-Requested-With']).toBe('phyxo')
    expect(JSON.parse(options.body)).toEqual({ rate: 4 })
  })

  it('changes the privacy level with a merge patch', async () => {
    const fetch = stubFetch({ id: 12, level: 8 })

    await setPrivacyLevel('/', 12, '8')

    const [url, options] = fetch.mock.calls[0]
    expect(url).toBe('/api/admin/images/12')
    expect(options.method).toBe('PATCH')
    expect(options.headers['Content-Type']).toBe('application/merge-patch+json')
    expect(JSON.parse(options.body)).toEqual({ level: 8 })
  })

  it('searches tags by name without the Phyxo header', async () => {
    const fetch = stubFetch({ member: [{ id: 5, name: 'Sea' }] })

    expect(await searchTags('/', 'se a')).toEqual([{ id: 5, name: 'Sea' }])

    const [url, options] = fetch.mock.calls[0]
    expect(url).toBe('/api/tags?name=se%20a')
    expect(options.headers['X-Requested-With']).toBeUndefined()
  })

  it('sends existing tags by id and new tags by name', async () => {
    const fetch = stubFetch({ imageId: 12, tags: [] })

    await setImageTags('/', 12, ['~~5~~', 'Sunset sky', ' ', '~~7~~'])

    const [url, options] = fetch.mock.calls[0]
    expect(url).toBe('/api/images/12/tags')
    expect(options.method).toBe('PUT')
    expect(JSON.parse(options.body)).toEqual({
      tagIds: [5, 7],
      newTags: ['Sunset sky'],
    })
  })

  it('reports the violations of a refused change', async () => {
    stubFetch(
      {
        violations: [
          {
            propertyPath: 'newTags',
            message: 'Only existing tags can be added to an image.',
          },
        ],
      },
      422
    )

    await expect(setImageTags('/', 12, ['New'])).rejects.toThrow(
      'Only existing tags can be added to an image.'
    )
  })
})
