import 'selectize'
import './LocalStorageCache'
import { AlbumsApi } from './albums-api'
import { adminApiClient } from './api-client'

$(function () {
  if ($('#addAlbumForm').length === 0) {
    return
  }

  if (phyxo === undefined || phyxo.categoriesCache === undefined) {
    return
  }

  const categoriesCache = new CategoriesCache(phyxo.categoriesCache)
  categoriesCache.selectize($('[data-selectize=categories]'), {
    filter: function (categories, options) {
      if (categories.length > 0) {
        jQuery('#albumSelection, .selectFiles, .showFieldset').show()
      }

      return categories
    },
  })

  $('[data-add-album]').pwgAddAlbum({ cache: categoriesCache })
})

$.fn.pwgAddAlbum = function (options) {
  if (!options.cache) {
    $.error('pwgAddAlbum: missing categories cache')
  }

  var $popup = $('#addAlbumForm')
  var albumsApi = new AlbumsApi(adminApiClient())

  function init() {
    if ($popup.data('init')) {
      return
    }
    $popup.data('init', true)

    options.cache.selectize($popup.find('[name="category_parent"]'), {
      default: 0,
      filter: function (categories) {
        categories.push({
          id: 0,
          fullname: '------------',
          pos: -1,
        })

        return categories
      },
    })

    $popup.find('form').on('submit', function (e) {
      e.preventDefault()

      $('#categoryNameError').text('')

      var albumParent = $popup.find('[name="category_parent"]'),
        parent_id = albumParent.val(),
        name = $popup.find('[name=category_name]').val(),
        target = $popup.data('target')

      $('#albumCreationLoading').show()

      albumsApi
        .create(name, parent_id != 0 ? parseInt(parent_id, 10) : null)
        .then(function (album) {
          $('#albumCreationLoading').hide()
          $('[data-add-album="' + target + '"]').colorbox.close()

          var newAlbum = album.id,
            newAlbum_name = album.fullName,
            newAlbum_pos =
              parent_id != 0
                ? albumParent[0].selectize.options[parent_id].pos + 0.5
                : -1

          var $albumSelect = $('[name="' + target + '"]')

          // target is a normal select
          if (!$albumSelect[0].selectize) {
            var new_option = $('<option/>')
              .attr('value', newAlbum)
              .attr('selected', 'selected')
              .text(newAlbum_name)

            $albumSelect.find('option').removeAttr('selected')

            if (parent_id == 0) {
              $albumSelect.prepend(new_option)
            } else {
              $albumSelect
                .find('option[value=' + parent_id + ']')
                .after(new_option)
            }
          } else {
            var selectize = $albumSelect[0].selectize

            if ($.isEmptyObject(selectize.options)) {
              options.cache.clear()
              options.cache.selectize($albumSelect, {
                default: newAlbum,
                value: newAlbum,
              })
            } else {
              $albumSelect[0].selectize.addOption({
                id: newAlbum,
                name: album.name,
                fullname: newAlbum_name,
                pos: newAlbum_pos,
              })

              $albumSelect[0].selectize.setValue(newAlbum)
            }
          }

          // the next page load fetches the albums again
          options.cache.clear()

          albumParent.val('')
          $('#albumSelection, .selectFiles, .showFieldset').show()
        })
        .catch(function (error) {
          $('#albumCreationLoading').hide()
          $('#categoryNameError').text(error.message).css('color', 'red')
        })
    })
  }

  this.colorbox({
    inline: true,
    href: '#addAlbumForm',
    onComplete: function () {
      init()
      $popup.data('target', $(this).data('addAlbum'))
      $popup.find('[name=category_name]').focus()
    },
  })

  return this
}
