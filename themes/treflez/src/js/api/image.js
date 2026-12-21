/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { apiRequest } from './request'

export function setPrivacyLevel(rootUrl, imageId, level) {
  return apiRequest(rootUrl, 'PATCH', `/admin/images/${imageId}`, {
    level: Number(level),
  })
}

export function rateImage(rootUrl, imageId, rate) {
  return apiRequest(rootUrl, 'PUT', `/images/${imageId}/rating`, {
    rate: Number(rate),
  })
}

export async function searchTags(rootUrl, query) {
  const data = await apiRequest(
    rootUrl,
    'GET',
    `/tags?name=${encodeURIComponent(query)}`
  )

  return data?.member ?? []
}

/**
 * Existing tags come as ~~id~~ from the tag select, new ones by their name.
 */
export function setImageTags(rootUrl, imageId, selectedTags) {
  const tagIds = []
  const newTags = []
  selectedTags.forEach((tag) => {
    const match = /^~~(\d+)~~$/.exec(tag)
    if (match) {
      tagIds.push(Number(match[1]))
    } else if (tag.trim() !== '') {
      newTags.push(tag.trim())
    }
  })

  return apiRequest(rootUrl, 'PUT', `/images/${imageId}/tags`, {
    tagIds,
    newTags,
  })
}
