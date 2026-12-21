import 'selectize'
import './LocalStorageCache'

$(function () {
  if (phyxo === undefined || phyxo.categoriesCache === undefined) {
    return
  }

  const categoriesCache = new CategoriesCache(phyxo.categoriesCache)
  categoriesCache.selectize($('[data-selectize="parent-categories"]'), {
    default: 0,
    filter: function (categories, options) {
      // an album cannot move into itself or into one of its sub-albums
      const albumId = parseInt(phyxo.cat_id, 10)
      const filtered = categories.filter(
        (category) =>
          category.id !== albumId &&
          !(category.ancestorIds ?? []).includes(albumId)
      )

      filtered.push({
        id: 0,
        fullname: '------------',
        pos: -1,
      })

      return filtered
    },
  })
})
