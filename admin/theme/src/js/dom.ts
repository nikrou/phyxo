/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

export function onReady(callback: () => void): void {
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', callback, { once: true })
  } else {
    callback()
  }
}

export function find<E extends Element = HTMLElement>(
  selector: string,
  root: ParentNode = document
): E | null {
  return root.querySelector<E>(selector)
}

export function findAll<E extends Element = HTMLElement>(
  selector: string,
  root: ParentNode = document
): E[] {
  return [...root.querySelectorAll<E>(selector)]
}

export function setVisible(
  target: string | HTMLElement | null,
  visible: boolean
): void {
  const elements = typeof target === 'string' ? findAll(target) : [target]
  elements.forEach((element) => {
    if (element !== null) {
      element.hidden = !visible
    }
  })
}

export function onClick(
  selector: string,
  callback: (element: HTMLElement) => void
): void {
  findAll(selector).forEach((element) => {
    element.addEventListener('click', (event) => {
      event.preventDefault()
      callback(element)
    })
  })
}

export function checkedValue(name: string): string | undefined {
  return find<HTMLInputElement>(`input[name="${name}"]:checked`)?.value
}

export function fieldValue(name: string): string {
  return (
    find<HTMLInputElement | HTMLSelectElement>(`[name="${name}"]`)?.value ?? ''
  )
}

export function isChecked(selector: string): boolean {
  return find<HTMLInputElement>(selector)?.checked ?? false
}

export interface SelectionButtons {
  all: string
  none: string
  invert: string
}

export function bindSelectionButtons(
  buttons: SelectionButtons,
  checkboxes: HTMLInputElement[],
  onSelectionChange: () => void
): void {
  const select = (selector: string, state: (checked: boolean) => boolean) =>
    onClick(selector, () => {
      checkboxes.forEach((checkbox) => {
        checkbox.checked = state(checkbox.checked)
      })
      onSelectionChange()
    })

  select(buttons.all, () => true)
  select(buttons.none, () => false)
  select(buttons.invert, (checked) => !checked)
}

/**
 * Makes a whole table cell react to a click, not only its checkbox.
 */
export function toggleCheckboxFromCell(cell: HTMLElement): void {
  cell.addEventListener('click', (event) => {
    const checkbox = find<HTMLInputElement>('input[type="checkbox"]', cell)
    if (checkbox !== null && event.target !== checkbox) {
      checkbox.click()
    }
  })
}
