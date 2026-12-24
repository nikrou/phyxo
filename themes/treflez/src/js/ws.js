import { addImagesToCaddie } from './api/caddie'
import { rateImage, setPrivacyLevel } from './api/image'

$.flashMessage = function (source, data) {
  $(source).find('.message').remove()
  $(source).hide().append(data).fadeIn(500) //.fadeOut(3000);
}

$.fn.flashMessage = function (data) {
  this.each(function () {
    new $.flashMessage(this, `<div class="message">${data}</div>`)
  })
}

$(function () {
  function showPrivacyLevel(level, label) {
    $('#dropdownPermissions').html(label)
    $('.permission-li').removeClass('active')
    $('#permission-' + level).addClass('active')
  }

  function showRating(rating) {
    $('#updateRate').html(phyxo_update_your_rating)
    $('#ratingScore').html(
      rating.score === null ? '' : String(Math.round(rating.score * 100) / 100)
    )
    let count_message = ''
    if (rating.count == 1) {
      count_message = phyxo_rating_1.replace('%d', rating.count)
    } else {
      count_message = phyxo_ratings.replace('%d', rating.count)
    }
    $('#ratingCount').html(' (' + count_message + ')')
  }

  $('#rateForm input[name="rating"]').change(function (e) {
    rateImage(phyxo_root_url, phyxo_image_id, this.value)
      .then(showRating)
      .catch((err) => console.log(err))
  })

  $('[data-action="setPrivacyLevel"]').click(function (e) {
    const level = $(this).data('level')
    const label = $(this).data('label')
    setPrivacyLevel(phyxo_root_url, $(this).data('id'), level)
      .then(() => showPrivacyLevel(level, label))
      .catch((err) => console.log(err))
  })

  $('[data-action="addToCaddie"]').click(async function (e) {
    e.preventDefault()

    try {
      await addImagesToCaddie(phyxo_root_url, [$(this).data('id')])
      $('.alert').addClass('alert-info').flashMessage($(this).data('added'))
    } catch (error) {
      $('.alert').addClass('alert-error').flashMessage(error.message)
    }
  })

  $('[data-action="addOrRemoveFavorite"]').on('submit', async function (e) {
    e.preventDefault()

    const form = this
    const button = form.querySelector('button')

    try {
      const response = await fetch(form.action, {
        method: 'POST',
        mode: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        body: new FormData(form),
      })
      const json = await response.json()
      if (!response.ok) {
        throw new Error(json.message)
      }

      form.action = json.href
      button.title = json.title
      $(button).find('i.fa').toggleClass('fa-heart fa-heart-o')
    } catch (error) {
      $('.alert').addClass('alert-error').flashMessage(error.message)
    }
  })
})
