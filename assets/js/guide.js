const guideDialog = document.getElementById('user-guide')
const guideOpenButton = document.querySelector('[data-guide-open]')
const guideCloseButton = document.querySelector('[data-guide-close]')

if (guideDialog && guideOpenButton && guideCloseButton) {
  guideOpenButton.addEventListener('click', () => guideDialog.showModal())
  guideCloseButton.addEventListener('click', () => guideDialog.close())
  guideDialog.addEventListener('click', (event) => {
    if (event.target === guideDialog) guideDialog.close()
  })
}

const videoGuideDialog = document.getElementById('admin-video-guide')
const videoGuideOpenButton = document.querySelector('[data-video-guide-open]')
const videoGuideCloseButton = document.querySelector('[data-video-guide-close]')
const videoGuidePlayer = videoGuideDialog?.querySelector('video')

if (videoGuideDialog && videoGuideOpenButton && videoGuideCloseButton && videoGuidePlayer) {
  videoGuideOpenButton.addEventListener('click', () => videoGuideDialog.showModal())
  videoGuideCloseButton.addEventListener('click', () => videoGuideDialog.close())
  videoGuideDialog.addEventListener('click', (event) => {
    if (event.target === videoGuideDialog) videoGuideDialog.close()
  })
  videoGuideDialog.addEventListener('close', () => videoGuidePlayer.pause())
}
