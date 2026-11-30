document.addEventListener('click', (event) => {
  const referenceToggle = event.target.closest('[data-reference-toggle]')
  if (referenceToggle) {
    const editor = referenceToggle.closest('[data-reference-editor]')
    const fields = editor?.querySelector('[data-reference-fields]')
    const field = editor?.querySelector('[data-reference-text]')
    if (!editor || !fields || !field) return

    const showFields = fields.hidden
    fields.hidden = !showFields
    referenceToggle.textContent = showFields ? 'Hapus referensi' : '＋ Tambah referensi'
    referenceToggle.setAttribute('aria-expanded', String(showFields))
    referenceToggle.classList.toggle('button-danger', showFields)
    referenceToggle.classList.toggle('button-outline', !showFields)
    if (showFields) {
      field.focus()
    } else {
      field.value = ''
    }
    return
  }

  const removeButton = event.target.closest('[data-remove-row]')
  if (removeButton) {
    const list = document.getElementById(removeButton.dataset.rowTarget)
    const controls = document.querySelector(`[data-row-controls="${removeButton.dataset.rowTarget}"]`)
    if (!list || !controls) return

    const row = Array.from(list.children).find((child) => child.dataset.rowIndex === removeButton.dataset.rowIndex)
    if (!row) return
    row.remove()
    updateRows(list, controls)
    return
  }

  const button = event.target.closest('[data-add-row]')
  if (!button) return

  const targetId = button.dataset.addRow
  const list = document.getElementById(targetId)
  const template = document.querySelector(`template[data-row-template="${targetId}"]`)
  if (!list || !template) return

  const maxRows = Number(list.dataset.maxRows || 0)
  if (maxRows > 0 && list.querySelectorAll('.content-entry').length >= maxRows) return

  const index = Number(list.dataset.nextIndex || 0)
  list.dataset.nextIndex = String(index + 1)

  const entry = template.content.cloneNode(true)
  entry.querySelectorAll('[name]').forEach((field) => {
    field.name = field.name.replaceAll('__INDEX__', String(index))
  })
  entry.querySelectorAll('.content-entry').forEach((row) => {
    row.dataset.rowIndex = String(index)
  })
  entry.querySelectorAll('summary strong').forEach((label) => {
    label.textContent = label.textContent.replaceAll('__ROW__', String(index + 1))
  })

  list.append(entry)
  const controls = document.querySelector(`[data-row-controls="${targetId}"]`)
  if (controls) updateRows(list, controls)
  updateTotalWeightWarnings()
  list.lastElementChild?.querySelector('input, textarea, select')?.focus()
})

document.addEventListener('input', (event) => {
  const field = event.target
  if (!field.matches('.session-weight-input')) return

  const session = field.closest('.session-entry')
  if (!session) return

  const weights = Array.from(session.querySelectorAll('.session-weight-input'))
  const total = session.querySelector('.session-weight-total')
  if (!total) return

  const hasValue = weights.some((input) => input.value.trim() !== '')
  if (!hasValue) {
    total.value = ''
    return
  }

  const sum = weights.reduce((value, input) => value + (Number(input.value) || 0), 0)
  total.value = String(Math.round((sum + Number.EPSILON) * 100) / 100)
  updateTotalWeightWarnings()
})

function updateRows(list, controls) {
  const labelText = controls.dataset.rowLabel || 'Baris'
  const rows = Array.from(list.children).filter((child) => child.matches('.content-entry'))
  const addButton = controls.querySelector(`[data-add-row="${list.id}"]`)
  const maxRows = Number(list.dataset.maxRows || 0)
  if (addButton && maxRows > 0) addButton.hidden = rows.length >= maxRows
  controls.querySelectorAll('[data-remove-row]').forEach((button) => button.remove())

  rows.forEach((row, index) => {
    const label = row.querySelector('summary strong')
    if (label) label.textContent = `${labelText} ${index + 1}`

    const button = document.createElement('button')
    button.className = 'button button-danger'
    button.type = 'button'
    button.dataset.removeRow = ''
    button.dataset.rowTarget = list.id
    button.dataset.rowIndex = row.dataset.rowIndex
    button.setAttribute('aria-label', `Hapus ${labelText.toLowerCase()} ${index + 1}`)
    button.textContent = `Hapus ${labelText} ${index + 1}`
    controls.append(button)
  })
}


function formatWeightNumber(num) {
  return String(Math.round((num + Number.EPSILON) * 100) / 100)
}

const LEARNING_GROUP_KEYS = new Set(['modalitas', 'bentuk', 'strategi', 'metode', 'pengalaman'])

function updateTotalWeightWarnings() {
  const form = document.querySelector('form.content-editor')
  if (!form) return

  // 1. Total bobot seluruh sesi pertemuan, validasi kolom wajib (*), Durasi Waktu, & Kriteria Penilaian
  const sessionList = document.getElementById('content-rows-rincianSesi')
  const sessionBanner = document.getElementById('session-total-weight-banner')
  let sessionSum = 0
  let sessionCount = 0
  const missingCriteriaSessions = []
  const missingDurationSessions = []
  const missingRequiredSessions = []

  if (sessionList) {
    sessionList.querySelectorAll('.session-entry').forEach((entry, idx) => {
      sessionCount++
      const totalInput = entry.querySelector('.session-weight-total')
      const val = Number(totalInput?.value || 0)
      if (!Number.isNaN(val)) sessionSum += val

      // Check required comment boxes in the session (including Sumber modul / pustaka)
      const missingLearningLabels = []
      let isPustakaMissing = false
      let hasAnyMissingRequired = false

      entry.querySelectorAll('[data-session-required]').forEach((reqField) => {
        const key = reqField.dataset.sessionRequired || ''
        const label = reqField.dataset.fieldLabel || key
        const isEmpty = reqField.value.trim() === ''

        if (isEmpty) {
          reqField.setAttribute('aria-invalid', 'true')
          hasAnyMissingRequired = true
          if (key === 'pustaka') {
            isPustakaMissing = true
          } else if (LEARNING_GROUP_KEYS.has(key)) {
            missingLearningLabels.push(label)
          }
        } else {
          reqField.removeAttribute('aria-invalid')
        }
      })

      const pustakaWarningBox = entry.querySelector('[data-pustaka-warning]')
      if (pustakaWarningBox) {
        if (isPustakaMissing) {
          pustakaWarningBox.hidden = false
          pustakaWarningBox.textContent = `Peringatan Sesi ${idx + 1}: Wajib mengisi kolom Sumber modul (tidak boleh dikosongkan).`
        } else {
          pustakaWarningBox.hidden = true
          pustakaWarningBox.textContent = ''
        }
      }

      const learningWarningBox = entry.querySelector('[data-learning-warning]')
      if (learningWarningBox) {
        if (missingLearningLabels.length > 0) {
          learningWarningBox.hidden = false
          learningWarningBox.textContent = `Peringatan Sesi ${idx + 1}: Wajib mengisi kolom ${missingLearningLabels.join(', ')}.`
        } else {
          learningWarningBox.hidden = true
          learningWarningBox.textContent = ''
        }
      }

      if (hasAnyMissingRequired) {
        missingRequiredSessions.push(`Sesi ${idx + 1}`)
      }

      // Check minimal 1 duration (Durasi daring or Durasi luring)
      const daringField = entry.querySelector('textarea[name$="[durasiDaring]"]')
      const luringField = entry.querySelector('textarea[name$="[durasiLuring]"]')
      const durationWarningBox = entry.querySelector('[data-duration-warning]')

      const hasDaring = daringField && daringField.value.trim() !== ''
      const hasLuring = luringField && luringField.value.trim() !== ''
      const isDurationValid = hasDaring || hasLuring

      if (!isDurationValid) {
        missingDurationSessions.push(`Sesi ${idx + 1}`)
        if (durationWarningBox) {
          durationWarningBox.hidden = false
          durationWarningBox.textContent = `Peringatan Sesi ${idx + 1}: Wajib mengisi minimal salah satu antara Durasi daring (online) atau Durasi luring (offline). Kedua kolom tidak boleh kosong.`
        }
        if (daringField) daringField.setAttribute('aria-invalid', 'true')
        if (luringField) luringField.setAttribute('aria-invalid', 'true')
      } else {
        if (durationWarningBox) durationWarningBox.hidden = true
        if (daringField) daringField.removeAttribute('aria-invalid')
        if (luringField) luringField.removeAttribute('aria-invalid')
      }

      // Check minimal 1 criteria (Kriteria unjuk kerja or Kriteria tugas)
      const unjukField = entry.querySelector('textarea[name$="[kriteriaUnjukKerja]"]')
      const tugasField = entry.querySelector('textarea[name$="[kriteriaTugas]"]')
      const warningBox = entry.querySelector('[data-criteria-warning]')

      const hasUnjuk = unjukField && unjukField.value.trim() !== ''
      const hasTugas = tugasField && tugasField.value.trim() !== ''
      const isCriteriaValid = hasUnjuk || hasTugas

      if (!isCriteriaValid) {
        missingCriteriaSessions.push(`Sesi ${idx + 1}`)
        if (warningBox) {
          warningBox.hidden = false
          warningBox.textContent = `Peringatan Sesi ${idx + 1}: Wajib mengisi minimal salah satu antara Kriteria unjuk kerja atau Kriteria tugas.`
        }
        if (unjukField) unjukField.setAttribute('aria-invalid', 'true')
        if (tugasField) tugasField.setAttribute('aria-invalid', 'true')
      } else {
        if (warningBox) warningBox.hidden = true
        if (unjukField) unjukField.removeAttribute('aria-invalid')
        if (tugasField) tugasField.removeAttribute('aria-invalid')
      }
    })
  }
  sessionSum = Math.round((sessionSum + Number.EPSILON) * 100) / 100

  if (sessionBanner) {
    if (sessionCount === 0) {
      sessionBanner.className = 'weight-summary is-invalid'
      sessionBanner.textContent = 'Peringatan: Belum ada sesi pertemuan. Total bobot seluruh sesi harus tepat 100%.'
    } else if (sessionSum < 100) {
      const diff = formatWeightNumber(100 - sessionSum)
      sessionBanner.className = 'weight-summary is-invalid'
      sessionBanner.textContent = `Peringatan: Total bobot seluruh sesi saat ini ${formatWeightNumber(sessionSum)}% (kurang ${diff}% dari 100%). Total bobot harus tepat 100%.`
    } else if (sessionSum > 100) {
      const diff = formatWeightNumber(sessionSum - 100)
      sessionBanner.className = 'weight-summary is-invalid'
      sessionBanner.textContent = `Peringatan: Total bobot seluruh sesi saat ini ${formatWeightNumber(sessionSum)}% (melebihi 100% sebesar ${diff}%). Total bobot harus tepat 100%.`
    } else {
      sessionBanner.className = 'weight-summary is-valid'
      sessionBanner.textContent = 'Total bobot seluruh sesi pertemuan sudah tepat 100%.'
    }
  }

  // 2. Total bobot tabel penilaian (Sub-CPMK)
  const assessmentList = document.getElementById('content-rows-penilaian')
  const assessmentBanner = document.getElementById('assessment-total-weight-banner')
  let assessmentSum = 0
  let assessmentCount = 0
  if (assessmentList) {
    assessmentList.querySelectorAll('.content-entry').forEach((entry) => {
      const bobotInput = entry.querySelector('input[name$="[bobot]"]')
      if (bobotInput && bobotInput.value.trim() !== '') {
        assessmentCount++
        const val = Number(bobotInput.value || 0)
        if (!Number.isNaN(val)) assessmentSum += val
      }
    })
  }
  assessmentSum = Math.round((assessmentSum + Number.EPSILON) * 100) / 100

  if (assessmentBanner) {
    if (assessmentCount === 0) {
      assessmentBanner.className = 'weight-summary is-invalid'
      assessmentBanner.textContent = 'Peringatan: Tabel penilaian belum diisi. Total bobot penilaian harus tepat 100%.'
    } else if (assessmentSum < 100) {
      const diff = formatWeightNumber(100 - assessmentSum)
      assessmentBanner.className = 'weight-summary is-invalid'
      assessmentBanner.textContent = `Peringatan: Total bobot pada tabel penilaian saat ini ${formatWeightNumber(assessmentSum)}% (kurang ${diff}% dari 100%). Total bobot harus tepat 100%.`
    } else if (assessmentSum > 100) {
      const diff = formatWeightNumber(assessmentSum - 100)
      assessmentBanner.className = 'weight-summary is-invalid'
      assessmentBanner.textContent = `Peringatan: Total bobot pada tabel penilaian saat ini ${formatWeightNumber(assessmentSum)}% (melebihi 100% sebesar ${diff}%). Total bobot harus tepat 100%.`
    } else {
      assessmentBanner.className = 'weight-summary is-valid'
      assessmentBanner.textContent = 'Total bobot pada tabel penilaian sudah tepat 100%.'
    }
  }

  return { sessionSum, assessmentCount, assessmentSum, missingCriteriaSessions, missingDurationSessions, missingRequiredSessions }
}

document.addEventListener('input', (event) => {
  if (
    event.target.matches(
      'input[name^="content[penilaian]"][name$="[bobot]"], .session-weight-input, [data-session-required], textarea[name$="[durasiDaring]"], textarea[name$="[durasiLuring]"], textarea[name$="[kriteriaUnjukKerja]"], textarea[name$="[kriteriaTugas]"]'
    )
  ) {
    updateTotalWeightWarnings()
  }
})

document.addEventListener('focusout', (event) => {
  if (
    event.target.matches(
      '[data-session-required], textarea[name$="[durasiDaring]"], textarea[name$="[durasiLuring]"], textarea[name$="[kriteriaUnjukKerja]"], textarea[name$="[kriteriaTugas]"]'
    )
  ) {
    updateTotalWeightWarnings()
  }
})

document.addEventListener('DOMContentLoaded', () => {
  updateTotalWeightWarnings()
  const form = document.querySelector('form.content-editor')
  if (!form) return
  form.addEventListener('submit', (event) => {
    const submitter = event.submitter
    if (submitter && submitter.value === 'submit_content') {
      const { sessionSum, assessmentCount, assessmentSum, missingCriteriaSessions, missingDurationSessions, missingRequiredSessions } = updateTotalWeightWarnings()
      if (
        missingRequiredSessions.length > 0 ||
        missingDurationSessions.length > 0 ||
        missingCriteriaSessions.length > 0 ||
        sessionSum !== 100 ||
        (assessmentCount > 0 && assessmentSum !== 100)
      ) {
        event.preventDefault()
        const firstInvalidField = form.querySelector('.session-entry [data-session-required][aria-invalid="true"]')
        if (firstInvalidField) {
          const parentDetails = firstInvalidField.closest('details.session-entry')
          if (parentDetails) parentDetails.open = true
          const pustakaWarn = parentDetails?.querySelector('[data-pustaka-warning]:not([hidden])')
          const learningWarn = parentDetails?.querySelector('[data-learning-warning]:not([hidden])')
          if (pustakaWarn && firstInvalidField.dataset.sessionRequired === 'pustaka') {
            pustakaWarn.scrollIntoView({ behavior: 'smooth', block: 'center' })
          } else if (learningWarn) {
            learningWarn.scrollIntoView({ behavior: 'smooth', block: 'center' })
          } else {
            firstInvalidField.scrollIntoView({ behavior: 'smooth', block: 'center' })
          }
          firstInvalidField.focus({ preventScroll: true })
          return
        }
        const firstDurationWarning = form.querySelector('[data-duration-warning]:not([hidden])')
        if (firstDurationWarning) {
          const parentDetails = firstDurationWarning.closest('details.session-entry')
          if (parentDetails) parentDetails.open = true
          firstDurationWarning.scrollIntoView({ behavior: 'smooth', block: 'center' })
          parentDetails?.querySelector('textarea[name$="[durasiDaring]"]')?.focus({ preventScroll: true })
          return
        }
        const firstInvalidWarning = form.querySelector('[data-criteria-warning]:not([hidden])')
        if (firstInvalidWarning) {
          const parentDetails = firstInvalidWarning.closest('details.session-entry')
          if (parentDetails) parentDetails.open = true
          firstInvalidWarning.scrollIntoView({ behavior: 'smooth', block: 'center' })
          return
        }
        if (assessmentCount > 0 && assessmentSum !== 100) {
          document.getElementById('assessment-total-weight-banner')?.scrollIntoView({ behavior: 'smooth', block: 'center' })
          return
        }
        document.getElementById('session-total-weight-banner')?.scrollIntoView({ behavior: 'smooth', block: 'center' })
      }
    }
  })
})
