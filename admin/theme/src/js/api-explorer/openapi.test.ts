/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { describe, expect, it } from 'vitest'
import { type OpenApiDocument, MissingParameterError, buildRequestUrl, exampleOf, listOperations, serverUrl } from './openapi'

function document(servers?: { url: string }[]): OpenApiDocument {
  return {
    openapi: '3.1.0',
    info: { title: 'Phyxo API', version: '1.0.0' },
    ...(servers === undefined ? {} : { servers }),
    paths: {
      '/api/me': { get: { operationId: 'api_me_get', tags: ['Me'] } },
      '/api/images': {
        get: {
          operationId: 'api_images_get_collection',
          tags: ['Image'],
          parameters: [
            { name: 'album', in: 'query', schema: { type: 'integer' } },
            { name: 'q', in: 'query', schema: { type: 'string' } },
          ],
        },
      },
      '/api/me/tokens/{id}': {
        delete: {
          operationId: 'api_metokens_id_delete',
          tags: ['ApiToken'],
          parameters: [{ name: 'id', in: 'path', required: true, schema: { type: 'string' } }],
        },
      },
      '/api/admin/images/{id}': {
        patch: { operationId: 'api_adminimages_id_patch', tags: ['AdminImage'] },
      },
      '/api/admin/derivatives/missing': {
        get: { operationId: 'api_admin_derivatives_missing', tags: ['Derivative'] },
      },
      '/api/me/tokens': {
        post: {
          operationId: 'api_metokens_post',
          tags: ['ApiToken'],
          requestBody: { content: { 'application/json': { schema: { $ref: '#/components/schemas/CreateToken' } } } },
        },
      },
    },
    components: {
      schemas: {
        CreateToken: {
          type: 'object',
          properties: {
            id: { type: 'integer', readOnly: true },
            name: { type: 'string', default: '' },
            expiresAt: { type: ['string', 'null'], format: 'date-time' },
          },
        },
      },
    },
  }
}

function operation(apiDocument: OpenApiDocument, id: string) {
  const found = listOperations(apiDocument).find((candidate) => candidate.id === id)
  if (found === undefined) {
    throw new Error(`No operation ${id}`)
  }

  return found
}

describe('serverUrl', () => {
  it('is the base URL of the site, without trailing slash', () => {
    expect(serverUrl(document([{ url: '/phyxo/dev' }]))).toBe('/phyxo/dev')
    expect(serverUrl(document([{ url: '/' }]))).toBe('')
    expect(serverUrl(document())).toBe('')
  })
})

describe('buildRequestUrl', () => {
  it('prefixes the path with the server URL when Phyxo is not at the root of the domain', () => {
    const apiDocument = document([{ url: '/phyxo/dev' }])

    expect(buildRequestUrl(apiDocument, operation(apiDocument, 'api_me_get'), {})).toBe('/phyxo/dev/api/me')
  })

  it('keeps the path as it is at the root of the domain', () => {
    const apiDocument = document([{ url: '/' }])

    expect(buildRequestUrl(apiDocument, operation(apiDocument, 'api_me_get'), {})).toBe('/api/me')
  })

  it('replaces the path parameters, encoded', () => {
    const apiDocument = document([{ url: '/phyxo/dev' }])

    expect(buildRequestUrl(apiDocument, operation(apiDocument, 'api_metokens_id_delete'), { 'path:id': ' 1/2 ' })).toBe('/phyxo/dev/api/me/tokens/1%2F2')
  })

  it('adds only the query parameters that have a value', () => {
    const apiDocument = document([{ url: '/' }])

    expect(buildRequestUrl(apiDocument, operation(apiDocument, 'api_images_get_collection'), { 'query:album': '3', 'query:q': '' })).toBe('/api/images?album=3')
  })

  it('refuses a missing path parameter', () => {
    const apiDocument = document([{ url: '/' }])

    expect(() => buildRequestUrl(apiDocument, operation(apiDocument, 'api_metokens_id_delete'), {})).toThrow(MissingParameterError)
  })
})

describe('exampleOf', () => {
  it('builds a request body from the schema, without the read-only properties', () => {
    const apiDocument = document()
    const requestBody = operation(apiDocument, 'api_metokens_post').requestBody

    expect(exampleOf(apiDocument, requestBody?.content['application/json']?.schema)).toEqual({ name: '', expiresAt: null })
  })
})

describe('listOperations', () => {
  it('sorts the operations by group, public ones first, then by path', () => {
    expect(listOperations(document()).map((apiOperation) => apiOperation.id)).toEqual([
      'api_metokens_post',
      'api_metokens_id_delete',
      'api_admin_derivatives_missing',
      'api_images_get_collection',
      'api_adminimages_id_patch',
      'api_me_get',
    ])
  })

  it('groups admin operations with the public ones of the same resource', () => {
    expect(operation(document(), 'api_adminimages_id_patch')).toMatchObject({ group: 'Image', admin: true })
    expect(operation(document(), 'api_images_get_collection')).toMatchObject({ group: 'Image', admin: false })
  })

  it('marks the operations under /api/admin as admin whatever their tag', () => {
    expect(operation(document(), 'api_admin_derivatives_missing')).toMatchObject({ group: 'Derivative', admin: true })
  })

  it('keeps a tag that only starts with the word Admin', () => {
    const apiDocument = document()
    apiDocument.paths['/api/administrators'] = { get: { operationId: 'api_administrators_get', tags: ['Administrators'] } }

    expect(operation(apiDocument, 'api_administrators_get')).toMatchObject({ group: 'Administrators', admin: false })
  })
})
