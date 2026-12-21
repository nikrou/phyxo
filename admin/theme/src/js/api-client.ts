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

export interface Violation {
  propertyPath?: string
  message: string
}

export interface ApiErrorBody {
  detail?: string
  description?: string
  violations?: Violation[]
}

export interface Collection<T> {
  member?: T[]
  totalItems?: number
}

export class ApiError extends Error {
  constructor(
    message: string,
    readonly status: number,
    readonly body: ApiErrorBody | null = null
  ) {
    super(message)
    this.name = 'ApiError'
  }
}

export interface ApiClientOptions {
  rootUrl: string
  fetch?: typeof fetch
}

function errorMessage(body: ApiErrorBody | null, response: Response): string {
  if (body?.violations !== undefined && body.violations.length > 0) {
    return body.violations.map((violation) => violation.message).join(' ')
  }

  return (
    body?.detail ??
    body?.description ??
    `${response.status} ${response.statusText}`.trim()
  )
}

function parseBody(text: string): unknown {
  if (text === '') {
    return null
  }

  try {
    return JSON.parse(text)
  } catch {
    return null
  }
}

/**
 * Calls the REST API with the session cookie of the administrator.
 */
export class ApiClient {
  private readonly rootUrl: string
  private readonly fetch: typeof fetch

  constructor({
    rootUrl,
    fetch: baseFetch = (...args) => window.fetch(...args),
  }: ApiClientOptions) {
    this.rootUrl = rootUrl.endsWith('/') ? rootUrl : `${rootUrl}/`
    this.fetch = baseFetch
  }

  url(path: string): string {
    return `${this.rootUrl}api${path}`
  }

  async request<T>(method: string, path: string, body?: unknown): Promise<T> {
    const headers: Record<string, string> = { Accept: 'application/ld+json' }
    const init: RequestInit = { method, headers, credentials: 'same-origin' }

    // without it the API refuses an unsafe request that carries the session cookie
    if (!SAFE_METHODS.includes(method.toUpperCase())) {
      headers['X-Requested-With'] = 'phyxo'
    }

    if (body !== undefined) {
      headers['Content-Type'] =
        method.toUpperCase() === 'PATCH'
          ? 'application/merge-patch+json'
          : 'application/json'
      init.body = JSON.stringify(body)
    }

    const response = await this.fetch(this.url(path), init)
    const data = parseBody(await response.text())

    if (!response.ok) {
      const errorBody =
        typeof data === 'object' && data !== null
          ? (data as ApiErrorBody)
          : null
      throw new ApiError(
        errorMessage(errorBody, response),
        response.status,
        errorBody
      )
    }

    return data as T
  }

  async fetchAll<T>(path: string, itemsPerPage = 500): Promise<T[]> {
    const separator = path.includes('?') ? '&' : '?'
    const items: T[] = []

    for (let page = 1; ; page++) {
      const data = await this.request<Collection<T> | null>(
        'GET',
        `${path}${separator}page=${page}&itemsPerPage=${itemsPerPage}`
      )
      const members = data?.member ?? []
      items.push(...members)

      if (
        members.length === 0 ||
        data?.totalItems === undefined ||
        items.length >= data.totalItems
      ) {
        return items
      }
    }
  }
}

export interface Failure<T> {
  item: T
  error: Error
}

/**
 * Sends one request per item, all at once, and tells which ones failed.
 */
export async function forEachItem<T, R>(
  items: T[],
  request: (item: T) => Promise<R>
): Promise<{ succeeded: R[]; failed: Failure<T>[] }> {
  const results = await Promise.allSettled(items.map((item) => request(item)))
  const succeeded: R[] = []
  const failed: Failure<T>[] = []

  results.forEach((result, index) => {
    const item = items[index] as T
    if (result.status === 'fulfilled') {
      succeeded.push(result.value)
    } else {
      failed.push({
        item,
        error:
          result.reason instanceof Error
            ? result.reason
            : new Error(String(result.reason)),
      })
    }
  })

  return { succeeded, failed }
}

declare global {
  interface Window {
    phyxo_root_url?: string
  }
}

export function adminApiClient(): ApiClient {
  return new ApiClient({ rootUrl: window.phyxo_root_url ?? '/' })
}
