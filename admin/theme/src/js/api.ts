/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import 'rapidoc'
import '../scss/api.scss'
import { addPhyxoHeader, rapidocAttributes } from './api-explorer/rapidoc'

const root = document.querySelector<HTMLElement>('#api-reference')
if (root !== null) {
  const rapidoc = document.createElement('rapi-doc')
  for (const [name, value] of Object.entries(
    rapidocAttributes(
      root.dataset.openapiUrl ?? '',
      root.dataset.serverUrl ?? window.location.origin,
      root.dataset.cssFile ?? ''
    )
  )) {
    rapidoc.setAttribute(name, value)
  }
  // the colour of the admin instead of the orange of RapiDoc
  const primaryColor = getComputedStyle(document.documentElement)
    .getPropertyValue('--bs-primary')
    .trim()
  if (primaryColor !== '') {
    rapidoc.setAttribute('primary-color', primaryColor)
  }
  rapidoc.addEventListener('before-try', (event) => {
    if (event instanceof CustomEvent) {
      addPhyxoHeader(event.detail.request)
    }
  })
  root.append(rapidoc)
}
