const noteList = document.getElementById('review-note-list')
const noteTemplate = document.getElementById('review-note-template')
const addNoteButton = document.getElementById('add-review-note')
const noteActions = document.getElementById('review-note-actions')

if (noteList && noteTemplate && addNoteButton && noteActions) {
  const syncNotes = () => {
    const rows = Array.from(noteList.querySelectorAll('[data-review-note-row]'))
    rows.forEach((row, index) => {
      row.querySelectorAll('[name]').forEach((field) => {
        field.name = field.name.replace(/notes\[\d+\]/, `notes[${index}]`)
      })
      const removeButton = row.querySelector('[data-remove-review-note]')
      if (removeButton) {
        removeButton.setAttribute('aria-label', `Hapus catatan revisi ${index + 1}`)
      }
    })
    if (rows.length > 0) {
      rows[rows.length - 1].querySelector('.note-row-actions')?.append(addNoteButton)
    } else {
      noteActions.append(addNoteButton)
    }
  }

  addNoteButton.addEventListener('click', () => {
    noteList.append(noteTemplate.content.cloneNode(true))
    syncNotes()
    noteList.lastElementChild?.querySelector('textarea')?.focus()
  })

  noteList.addEventListener('click', (event) => {
    const removeButton = event.target.closest('[data-remove-review-note]')
    if (!removeButton) return

    removeButton.closest('[data-review-note-row]')?.remove()
    syncNotes()
  })

  syncNotes()
}
