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
import { addPhyxoHeader, rapidocAttributes } from './rapidoc'

describe('rapidocAttributes', () => {
  it('uses the absolute URL of the gallery as the only server', () => {
    expect(
      rapidocAttributes(
        '/phyxo/api/docs.jsonopenapi',
        'http://localhost/phyxo',
        ''
      )
    ).toMatchObject({
      'spec-url': '/phyxo/api/docs.jsonopenapi',
      'server-url': 'http://localhost/phyxo',
      'default-api-server': 'http://localhost/phyxo',
      'allow-server-selection': 'false',
    })
  })

  it('tries the requests in the page, with the session', () => {
    expect(
      rapidocAttributes('/api/docs.jsonopenapi', 'http://localhost', '')
    ).toMatchObject({
      'try-style': 'inline',
      'fetch-credentials': 'same-origin',
      'persist-auth': 'false',
    })
  })

  it('loads nothing from elsewhere', () => {
    expect(
      rapidocAttributes('/api/docs.jsonopenapi', 'http://localhost', '')
    ).toMatchObject({
      'allow-spec-url-load': 'false',
      'allow-spec-file-load': 'false',
      'mock-server': 'false',
      mcp: 'false',
    })
  })

  it('shows the fields of the schemas with their descriptions', () => {
    expect(
      rapidocAttributes('/api/docs.jsonopenapi', 'http://localhost', '')
    ).toMatchObject({
      'show-info': 'false',
      'default-schema-tab': 'schema',
      'schema-description-expanded': 'true',
    })
  })
})

describe('rapidocAttributes, appearance', () => {
  it('gives RapiDoc the stylesheet of the page to copy into its shadow DOM', () => {
    expect(
      rapidocAttributes(
        '/api/docs.jsonopenapi',
        'http://localhost',
        '/admin/theme/build/css/api.0123.css'
      )
    ).toMatchObject({ 'css-file': '/admin/theme/build/css/api.0123.css' })
  })

  it('shows the whole HTTP method in the navigation', () => {
    expect(
      rapidocAttributes('/api/docs.jsonopenapi', 'http://localhost', '')
    ).toMatchObject({ 'show-method-in-nav-bar': 'as-colored-text' })
  })
})

describe('addPhyxoHeader', () => {
  it('adds the Phyxo header to unsafe requests only', () => {
    const deleteRequest = {
      method: 'DELETE',
      headers: new Headers({ Accept: 'application/json' }),
    }
    const getRequest = { method: 'GET', headers: new Headers() }

    addPhyxoHeader(deleteRequest)
    addPhyxoHeader(getRequest)

    expect(deleteRequest.headers.get('X-Requested-With')).toBe('phyxo')
    expect(deleteRequest.headers.get('Accept')).toBe('application/json')
    expect(getRequest.headers.has('X-Requested-With')).toBe(false)
  })

  it('accepts headers given as an object', () => {
    const request: { method: string; headers?: Record<string, string> } = {
      method: 'patch',
      headers: { Authorization: 'Bearer phyxo_x' },
    }

    addPhyxoHeader(request)

    expect(request.headers).toEqual({
      Authorization: 'Bearer phyxo_x',
      'X-Requested-With': 'phyxo',
    })
  })
})
