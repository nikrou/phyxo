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
import { AlbumsApi } from './albums-api'
import { ApiClient } from './api-client'
import { missingDerivativeUrls } from './derivatives-api'
import { deleteUserRates } from './rates-api'
import { TagsApi } from './tags-api'
import {
  parseUploadedImage,
  uploadErrorMessage,
  uploadFields,
  uploadSettings,
} from './upload-api'

function fakeClient(...bodies: unknown[]) {
  const fetch = vi.fn<typeof globalThis.fetch>()
  bodies.forEach((body) =>
    fetch.mockResolvedValueOnce(
      new Response(body === null ? null : JSON.stringify(body), {
        status: body === null ? 204 : 200,
      })
    )
  )

  return { client: new ApiClient({ rootUrl: '/phyxo/', fetch }), fetch }
}

function sent(
  fetch: ReturnType<typeof vi.fn<typeof globalThis.fetch>>,
  call = 0
): { url: string; init: RequestInit } {
  const [url, init] = fetch.mock.calls[call] as [string, RequestInit]

  return { url, init }
}

describe('AlbumsApi', () => {
  it('caches the albums in the gallery order, with their full names', async () => {
    const { client } = fakeClient({
      member: [
        {
          id: 3,
          name: 'Travels',
          parentId: null,
          ancestorIds: [],
          fullName: 'Travels',
          imageCount: 2,
        },
        {
          id: 7,
          name: 'Rome',
          parentId: 3,
          ancestorIds: [3],
          fullName: 'Travels / Rome',
          imageCount: 1,
        },
      ],
      totalItems: 2,
    })

    expect(await new AlbumsApi(client).listForCache()).toEqual([
      { id: 3, name: 'Travels', fullname: 'Travels', ancestorIds: [], pos: 0 },
      {
        id: 7,
        name: 'Rome',
        fullname: 'Travels / Rome',
        ancestorIds: [3],
        pos: 1,
      },
    ])
  })

  it('creates an album under a parent', async () => {
    const { client, fetch } = fakeClient({
      id: 8,
      name: 'Paris',
      parentId: 3,
      ancestorIds: [3],
      fullName: 'Travels / Paris',
      imageCount: 0,
    })

    expect((await new AlbumsApi(client).create('Paris', 3)).id).toBe(8)
    expect(sent(fetch).url).toBe('/phyxo/api/admin/albums')
    expect(sent(fetch).init.method).toBe('POST')
    expect(sent(fetch).init.body).toBe('{"name":"Paris","parentId":3}')
  })
})

describe('TagsApi', () => {
  it('caches the tags with the ids the forms send', async () => {
    const { client } = fakeClient({
      member: [{ id: 5, name: 'Sea' }],
      totalItems: 1,
    })

    expect(await new TagsApi(client).listForCache()).toEqual([
      { id: '~~5~~', name: 'Sea' },
    ])
  })
})

describe('upload', () => {
  it('posts to the images of the API with the Phyxo header', () => {
    const { client } = fakeClient()

    expect(uploadSettings(client)).toEqual({
      url: '/phyxo/api/admin/images',
      headers: { Accept: 'application/ld+json', 'X-Requested-With': 'phyxo' },
    })
  })

  it('sends the album, the level, the file name and an upload id the API accepts', () => {
    expect(uploadFields(3, 8, 'IMG 1.jpg', 'o_1h2.k')).toEqual({
      'albumIds[]': 3,
      level: 8,
      fileName: 'IMG 1.jpg',
      uploadId: 'o_1h2_k',
    })
  })

  it('reads the uploaded image and the errors', () => {
    expect(
      parseUploadedImage(
        '{"id":4,"name":"Sunset","thumbnailUrl":"/t.jpg","albumIds":[3]}'
      ).id
    ).toBe(4)
    expect(
      uploadErrorMessage(
        '{"violations":[{"propertyPath":"file","message":"Not an image."}]}'
      )
    ).toBe('Not an image.')
    expect(uploadErrorMessage('{"detail":"Access Denied."}')).toBe(
      'Access Denied.'
    )
    expect(uploadErrorMessage('<html>')).toBeNull()
    expect(uploadErrorMessage(undefined)).toBeNull()
  })
})

describe('missingDerivativeUrls', () => {
  it('asks for the given images and sizes', async () => {
    const { client, fetch } = fakeClient({
      member: [
        { imageId: 1, type: 'thumb', url: 'http://localhost/media/a-th.jpg' },
      ],
    })

    expect(
      await missingDerivativeUrls(client, [1, 2], ['thumb', 'medium'])
    ).toEqual(['http://localhost/media/a-th.jpg'])
    expect(sent(fetch).url).toBe(
      '/phyxo/api/admin/missing-derivatives?images=1%2C2&types=thumb%2Cmedium'
    )
  })

  it('asks nothing without images', async () => {
    const { client, fetch } = fakeClient()

    expect(await missingDerivativeUrls(client, [], [])).toEqual([])
    expect(fetch).not.toHaveBeenCalled()
  })
})

describe('deleteUserRates', () => {
  it('deletes the rate of a guest on an image', async () => {
    const { client, fetch } = fakeClient(null)

    await deleteUserRates(client, 2, { imageId: 9, anonymousId: '192.168.1' })

    expect(sent(fetch).url).toBe(
      '/phyxo/api/admin/users/2/rates?image=9&anonymousId=192.168.1'
    )
    expect(sent(fetch).init.method).toBe('DELETE')
  })

  it('deletes all the rates of a user', async () => {
    const { client, fetch } = fakeClient(null)

    await deleteUserRates(client, 5)

    expect(sent(fetch).url).toBe('/phyxo/api/admin/users/5/rates')
  })
})
