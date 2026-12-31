/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { find, findAll, onClick } from './dom'

function initFontCheckboxes(): void {
  const inputs = findAll<HTMLInputElement>(
    '.font-checkbox input[type="checkbox"], .font-checkbox input[type="radio"]'
  )
  const showStates = () =>
    inputs.forEach((input) => {
      const icon = input.previousElementSibling
      icon?.classList.toggle('fa-check-square', input.checked)
      icon?.classList.toggle('fa-square-o', !input.checked)
    })

  showStates()
  inputs.forEach((input) => input.addEventListener('change', showStates))
}

function initPhotosOrderCriteria(): void {
  const criteria = find('.order-criteria')
  const list = criteria && find('ol', criteria)
  if (criteria === null || list === null) {
    return
  }

  let nextIndex = Number(criteria.dataset.nextIndex)
  const listChanged = () => {
    const removeButtons = findAll<HTMLButtonElement>(
      '[data-remove-criterion]',
      list
    )
    removeButtons.forEach((button) => {
      button.disabled = removeButtons.length === 1
    })
  }
  const notifyForm = () =>
    list.dispatchEvent(new Event('input', { bubbles: true }))

  listChanged()
  criteria.addEventListener('click', (event) => {
    const button = (event.target as Element).closest('button')
    if (button?.matches('[data-add-criterion]')) {
      list.insertAdjacentHTML(
        'beforeend',
        (criteria.dataset.prototype ?? '').replaceAll(
          '__name__',
          String(nextIndex++)
        )
      )
      find('li:last-child select', list)?.focus()
    } else if (button?.matches('[data-remove-criterion]')) {
      button.closest('li')?.remove()
    } else {
      return
    }
    listChanged()
    notifyForm()
  })
}

function initWatermarkImage(): void {
  const select = find<HTMLSelectElement>('#watermark_configuration_image_file')
  const upload = find<HTMLInputElement>(
    '#watermark_configuration_image_new_file'
  )
  const preview = find<HTMLImageElement>('.watermark-preview')
  if (select === null || upload === null || preview === null) {
    return
  }

  const showPreview = () => {
    if (preview.src.startsWith('blob:')) {
      URL.revokeObjectURL(preview.src)
    }
    const file = upload.files?.[0]
    const url = file
      ? URL.createObjectURL(file)
      : select.selectedOptions[0]?.dataset.preview
    preview.hidden = url === undefined
    if (url === undefined) {
      preview.removeAttribute('src')
    } else {
      preview.src = url
    }
  }

  showPreview()
  upload.addEventListener('change', showPreview)
  select.addEventListener('change', () => {
    upload.value = ''
    showPreview()
  })
}

function initWatermarkPosition(): void {
  const position = find<HTMLSelectElement>(
    '#watermark_configuration_placement_position'
  )
  position?.addEventListener('change', () =>
    ['xpos', 'ypos'].forEach((field) =>
      find(`#watermark_configuration_placement_${field}`)
        ?.closest('.collapse')
        ?.classList.toggle('show', position.value === 'custom')
    )
  )
}

function initMailNotification(): void {
  const checkAll = (checked: boolean) =>
    findAll<HTMLInputElement>(
      '#notification_by_mail input[type="checkbox"]'
    ).forEach((checkbox) => {
      checkbox.checked = checked
    })

  onClick('#checkAllLink', () => checkAll(true))
  onClick('#uncheckAllLink', () => checkAll(false))
}

export function initConfiguration(): void {
  initFontCheckboxes()
  initPhotosOrderCriteria()
  initWatermarkImage()
  initWatermarkPosition()
  initMailNotification()
}
