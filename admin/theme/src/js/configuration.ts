/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { find, findAll, isChecked, onClick, setVisible } from './dom'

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
  const criteria = find('#order_filters')
  criteria?.addEventListener('click', (event) => {
    const button = (event.target as Element).closest('button')
    if (button === null) {
      return
    }
    event.preventDefault()

    if (button.matches('.add-filter')) {
      const copy = find('.filter', criteria)?.cloneNode(true)
      if (copy instanceof HTMLElement) {
        find<HTMLButtonElement>('.remove-filter', copy)!.disabled = false
        criteria.append(copy)
      }
    } else if (button.matches('.remove-filter')) {
      button.closest('.filter')?.remove()
    }
  })
}

function initMailTheme(): void {
  const inputs = findAll<HTMLInputElement>('input[name="mail_theme"]')
  inputs.forEach((input) =>
    input.addEventListener('change', () =>
      inputs.forEach((other) =>
        other
          .closest('.themeBox')
          ?.classList.toggle('themeDefault', other.checked)
      )
    )
  )
}

function showWhenChecked(checkbox: string, target: string): void {
  const show = () => setVisible(target, isChecked(checkbox))

  show()
  find(checkbox)?.addEventListener('change', show)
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
  initMailTheme()
  showWhenChecked('input[name="rate"]', '#rate_anonymous')
  showWhenChecked(
    'input[name="allow_user_registration"]',
    '#email_admin_on_new_user'
  )
  initWatermark()
  initMailNotification()
}
