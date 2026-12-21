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
import { ApiClient, ApiError, forEachItem } from './api-client'

function jsonResponse(body: unknown, status = 200): Response {
  return new Response(body === null ? null : JSON.stringify(body), {
    status,
    statusText: status === 200 ? 'OK' : 'Error',
  })
}

function clientReturning(...responses: Response[]) {
  const fetch = vi.fn<typeof globalThis.fetch>()
  responses.forEach((response) => fetch.mockResolvedValueOnce(response))

  return { client: new ApiClient({ rootUrl: '/phyxo', fetch }), fetch }
}

function sentRequest(
  fetch: ReturnType<typeof vi.fn<typeof globalThis.fetch>>,
  call = 0
): { url: string; init: RequestInit; headers: Record<string, string> } {
  const [url, init] = fetch.mock.calls[call] as [string, RequestInit]

  return { url, init, headers: init.headers as Record<string, string> }
}

describe('ApiClient.request', () => {
  it('reads under the root of the gallery with the session, without the Phyxo header', async () => {
    const { client, fetch } = clientReturning(jsonResponse({ id: 1 }))

    expect(await client.request('GET', '/admin/users/1')).toEqual({ id: 1 })

    const { url, init, headers } = sentRequest(fetch)
    expect(url).toBe('/phyxo/api/admin/users/1')
    expect(init.credentials).toBe('same-origin')
    expect(headers['X-Requested-With']).toBeUndefined()
  })

  it('sends the Phyxo header and a merge patch to change a resource', async () => {
    const { client, fetch } = clientReturning(jsonResponse({ id: 1 }))

    await client.request('PATCH', '/admin/users/1', { level: 8 })

    const { init, headers } = sentRequest(fetch)
    expect(headers['X-Requested-With']).toBe('phyxo')
    expect(headers['Content-Type']).toBe('application/merge-patch+json')
    expect(init.body).toBe('{"level":8}')
  })

  it('sends the Phyxo header to delete, and returns null for an empty response', async () => {
    const { client, fetch } = clientReturning(
      new Response(null, { status: 204 })
    )

    expect(await client.request('DELETE', '/admin/users/1')).toBeNull()
    expect(sentRequest(fetch).headers['X-Requested-With']).toBe('phyxo')
  })

  it('reports the violations of a refused request', async () => {
    const { client } = clientReturning(
      jsonResponse(
        {
          violations: [
            { propertyPath: 'email', message: 'Invalid email.' },
            { message: 'Too short.' },
          ],
        },
        422
      )
    )

    const error = await client
      .request('POST', '/admin/users', {})
      .catch((e: unknown) => e)

    expect(error).toBeInstanceOf(ApiError)
    expect((error as ApiError).status).toBe(422)
    expect((error as ApiError).message).toBe('Invalid email. Too short.')
  })

  it('reports the detail of an error, or its status when the body is not JSON', async () => {
    const { client } = clientReturning(
      jsonResponse({ detail: 'Access Denied.' }, 403),
      new Response('<html>', {
        status: 500,
        statusText: 'Internal Server Error',
      })
    )

    await expect(client.request('DELETE', '/admin/users/1')).rejects.toThrow(
      'Access Denied.'
    )
    await expect(client.request('GET', '/admin/users')).rejects.toThrow(
      '500 Internal Server Error'
    )
  })
})

describe('ApiClient.fetchAll', () => {
  it('loads every page of a collection', async () => {
    const { client, fetch } = clientReturning(
      jsonResponse({ member: [{ id: 1 }, { id: 2 }], totalItems: 3 }),
      jsonResponse({ member: [{ id: 3 }], totalItems: 3 })
    )

    expect(await client.fetchAll('/admin/users?username=j', 2)).toEqual([
      { id: 1 },
      { id: 2 },
      { id: 3 },
    ])
    expect(sentRequest(fetch, 0).url).toBe(
      '/phyxo/api/admin/users?username=j&page=1&itemsPerPage=2'
    )
    expect(sentRequest(fetch, 1).url).toBe(
      '/phyxo/api/admin/users?username=j&page=2&itemsPerPage=2'
    )
  })
})

describe('forEachItem', () => {
  it('tells which items failed', async () => {
    const result = await forEachItem([1, 2, 3], (n) =>
      n === 2 ? Promise.reject(new Error('no')) : Promise.resolve(n * 10)
    )

    expect(result.succeeded).toEqual([10, 30])
    expect(result.failed).toEqual([{ item: 2, error: new Error('no') }])
  })
})
