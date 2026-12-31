/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { adminApiClient } from './api-client'
import { find, findAll } from './dom'
import { deleteUserRates, type RatesSelection } from './rates-api'

/**
 * Buttons that delete rates (rating pages), after the confirmation dialog.
 */
export function initRatesDeletion(): void {
  let requested: DOMStringMap | null = null

  findAll('[data-delete-rates-of]').forEach((button) => {
    button.addEventListener('click', () => {
      requested = button.dataset
    })
  })

  find('#confirm-delete .btn-delete')?.addEventListener('click', async () => {
    if (requested === null) {
      return
    }

    const {
      deleteRatesOf = '',
      rateImage,
      rateAnonymousId,
      delete: deletedRows,
    } = requested
    const selection: RatesSelection = {}
    if (rateImage !== undefined) {
      selection.imageId = parseInt(rateImage, 10)
    }
    if (rateAnonymousId !== undefined) {
      selection.anonymousId = rateAnonymousId
    }

    try {
      await deleteUserRates(
        adminApiClient(),
        parseInt(deleteRatesOf, 10),
        selection
      )
      if (deletedRows !== undefined) {
        findAll(deletedRows).forEach((row) => row.remove())
      }
    } catch (error) {
      window.alert(error instanceof Error ? error.message : String(error))
    }
  })
}
