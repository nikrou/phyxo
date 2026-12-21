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

/**
 * Calls the REST API with the session cookie of the visitor.
 */
export async function apiRequest(rootUrl, method, path, body) {
  const headers = { Accept: 'application/ld+json' }
  // the API refuses an unsafe request with the session cookie that lacks this header (cross-site request forgery)
  if (!SAFE_METHODS.includes(method)) {
    headers['X-Requested-With'] = 'phyxo'
  }

  const options = {
    method,
    mode: 'same-origin',
    credentials: 'same-origin',
    headers,
  }
  if (body !== undefined) {
    headers['Content-Type'] =
      method === 'PATCH' ? 'application/merge-patch+json' : 'application/json'
    options.body = JSON.stringify(body)
  }

  const response = await fetch(`${rootUrl}api${path}`, options)
  const text = await response.text()
  let data = null
  try {
    data = text === '' ? null : JSON.parse(text)
  } catch {
    data = null
  }

  if (!response.ok) {
    const violations = data?.violations ?? []
    const message =
      violations.length > 0
        ? violations.map((violation) => violation.message).join(' ')
        : (data?.detail ?? `${response.status} ${response.statusText}`)
    throw new Error(message)
  }

  return data
}
