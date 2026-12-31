/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { type ApiClient, type ApiErrorBody } from './api-client'

export interface UploadedImage {
  id: number
  name: string
  thumbnailUrl: string | null
  albumIds: number[]
}

export interface UploadFields {
  [field: string]: string | number
}

/**
 * The API takes a file larger than the upload limits of PHP in chunks, put together by upload id.
 */
export function uploadFields(
  albumId: number,
  level: number,
  fileName: string,
  uploadId: string
): UploadFields {
  return {
    'albumIds[]': albumId,
    level,
    fileName,
    uploadId: uploadId.replace(/[^A-Za-z0-9_-]/g, '_').slice(0, 64),
  }
}

export function uploadSettings(client: ApiClient): {
  url: string
  headers: Record<string, string>
} {
  return {
    url: client.url('/admin/images'),
    // plupload sends the session cookie: the API refuses the upload without this header
    headers: { Accept: 'application/ld+json', 'X-Requested-With': 'phyxo' },
  }
}

export function parseUploadedImage(responseText: string): UploadedImage {
  return JSON.parse(responseText) as UploadedImage
}

export function uploadErrorMessage(
  responseText: string | undefined
): string | null {
  if (responseText === undefined || responseText === '') {
    return null
  }

  try {
    const body = JSON.parse(responseText) as ApiErrorBody
    if (body.violations !== undefined && body.violations.length > 0) {
      return body.violations.map((violation) => violation.message).join(' ')
    }

    return body.detail ?? body.description ?? null
  } catch {
    return null
  }
}

const SIZE_UNITS = ['size_b', 'size_kb', 'size_mb', 'size_gb', 'size_tb']

export function formatSize(
  size: number | undefined,
  label: (key: string) => string
): string {
  if (size === undefined || Number.isNaN(size)) {
    return label('size_n_a')
  }

  let unit = 0
  let value = size
  while (value > 1024 && unit < SIZE_UNITS.length - 1) {
    value /= 1024
    unit++
  }
  const decimals = unit > 1 ? 10 : 1

  return `${Math.round(value * decimals) / decimals} ${label(SIZE_UNITS[unit]!)}`
}
