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

function initWatermark(): void {
  onClick('#addWatermark, #newWatermark', () =>
    findAll('#new-watermark, #add-watermark').forEach((element) =>
      element.classList.toggle('d-none')
    )
  )

  findAll<HTMLInputElement>('input[name="watermark[position]"]').forEach(
    (input) =>
      input.addEventListener('change', () =>
        find('#positionCustomDetails')?.classList.toggle(
          'd-none',
          input.value !== 'custom'
        )
      )
  )

  const fileSelect = find<HTMLSelectElement>('select[name="watermark[file]"]')
  fileSelect?.addEventListener('change', () => {
    find('#seleted-watermark-file')?.setAttribute(
      'src',
      `${window.phyxo_root_url ?? '/'}${fileSelect.value}`
    )
  })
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
  initWatermark()
  initMailNotification()
}
