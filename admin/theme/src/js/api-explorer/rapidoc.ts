/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS']

interface TryRequest {
  method?: string
  headers?: Headers | Record<string, string>
}

/**
 * Nothing is loaded from elsewhere: no other specification, no mock server, no MCP export.
 */
export function rapidocAttributes(
  openapiUrl: string,
  serverUrl: string
): Record<string, string> {
  return {
    'spec-url': openapiUrl,
    // absolute: a relative server would be resolved against the page (/admin/api)
    'server-url': serverUrl,
    'default-api-server': serverUrl,
    'allow-server-selection': 'false',
    'render-style': 'focused',
    'try-style': 'inline',
    'allow-try': 'true',
    'show-curl-before-try': 'true',
    'fetch-credentials': 'same-origin',
    'allow-authentication': 'true',
    'persist-auth': 'false',
    'show-header': 'false',
    'allow-spec-url-load': 'false',
    'allow-spec-file-load': 'false',
    'allow-spec-file-download': 'true',
    'mock-server': 'false',
    mcp: 'false',
    'schema-style': 'table',
    'show-method-in-nav-bar': 'as-colored-block',
    'color-scheme': 'light',
    'update-route': 'true',
  }
}

/**
 * Unsafe requests authenticated by the session carry a header that a cross-site form cannot send.
 */
export function addPhyxoHeader(request: TryRequest): void {
  if (SAFE_METHODS.includes((request.method ?? 'GET').toUpperCase())) {
    return
  }

  if (request.headers instanceof Headers) {
    request.headers.set('X-Requested-With', 'phyxo')
  } else {
    request.headers = { ...request.headers, 'X-Requested-With': 'phyxo' }
  }
}
