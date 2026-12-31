/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { findAll } from './dom'
import { message } from './page-config'

function createDialog(): {
  dialog: HTMLDialogElement
  image: HTMLImageElement
  caption: HTMLElement
} {
  const dialog = document.createElement('dialog')
  dialog.className = 'image-preview'

  const closeButton = document.createElement('button')
  closeButton.type = 'button'
  closeButton.className = 'btn-close'
  closeButton.setAttribute('aria-label', message('close'))

  const figure = document.createElement('figure')
  const image = document.createElement('img')
  const caption = document.createElement('figcaption')
  figure.append(image, caption)
  dialog.append(closeButton, figure)
  document.body.append(dialog)

  closeButton.addEventListener('click', () => dialog.close())
  dialog.addEventListener('click', (event) => {
    if (event.target === dialog) {
      dialog.close()
    }
  })
  dialog.addEventListener('close', () => image.removeAttribute('src'))

  return { dialog, image, caption }
}

export function initImagePreviews(): void {
  const links = findAll<HTMLAnchorElement>('a.preview-box')
  if (links.length === 0) {
    return
  }

  const { dialog, image, caption } = createDialog()
  links.forEach((link) => {
    link.addEventListener('click', (event) => {
      event.preventDefault()
      image.src = link.href
      image.alt = link.title
      caption.textContent = link.title
      dialog.showModal()
    })
  })
}
