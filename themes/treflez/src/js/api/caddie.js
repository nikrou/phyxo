/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

export async function addImagesToCaddie(rootUrl, imageIds) {
  const response = await fetch(`${rootUrl}api/admin/caddie/images`, {
    method: 'POST',
    mode: 'same-origin',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ imageIds }),
  })

  if (!response.ok) {
    throw new Error(`${response.status} ${response.statusText}`)
  }
}
