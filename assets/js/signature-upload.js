(() => {
  const fileInputs = document.querySelectorAll('input[data-signature-input]');
  if (!fileInputs.length) return;

  function convertToTransparentPng(file) {
    return new Promise((resolve, reject) => {
      const reader = new FileReader();
      reader.onerror = () => reject(new Error('Gagal membaca file gambar.'));
      reader.onload = () => {
        const img = new Image();
        img.onerror = () => reject(new Error('Format gambar tidak didukung.'));
        img.onload = () => {
          const maxDim = 900;
          let width = img.naturalWidth || img.width;
          let height = img.naturalHeight || img.height;
          if (width > maxDim || height > maxDim) {
            const scale = Math.min(maxDim / width, maxDim / height);
            width = Math.max(1, Math.round(width * scale));
            height = Math.max(1, Math.round(height * scale));
          }

          const canvas = document.createElement('canvas');
          canvas.width = width;
          canvas.height = height;
          const ctx = canvas.getContext('2d', { willReadFrequently: true });
          ctx.drawImage(img, 0, 0, width, height);

          const imgData = ctx.getImageData(0, 0, width, height);
          const data = imgData.data;

          // Auto-remove white/light paper background & smooth ink edges
          let minX = width, minY = height, maxX = 0, maxY = 0;
          let hasInk = false;

          for (let y = 0; y < height; y++) {
            for (let x = 0; x < width; x++) {
              const i = (y * width + x) * 4;
              const a = data[i + 3];
              if (a < 15) {
                data[i + 3] = 0;
                continue;
              }
              const r = data[i];
              const g = data[i + 1];
              const b = data[i + 2];
              const lum = 0.299 * r + 0.587 * g + 0.114 * b;

              if (lum >= 215) {
                data[i + 3] = 0;
              } else if (lum > 165) {
                const ratio = (215 - lum) / (215 - 165);
                data[i + 3] = Math.round(a * ratio);
                if (data[i + 3] > 20) {
                  hasInk = true;
                  if (x < minX) minX = x;
                  if (x > maxX) maxX = x;
                  if (y < minY) minY = y;
                  if (y > maxY) maxY = y;
                }
              } else {
                // Darken ink slightly for crisp PDF contrast
                data[i] = Math.max(0, Math.round(r * 0.75));
                data[i + 1] = Math.max(0, Math.round(g * 0.75));
                data[i + 2] = Math.max(0, Math.round(b * 0.85));
                data[i + 3] = a;
                hasInk = true;
                if (x < minX) minX = x;
                if (x > maxX) maxX = x;
                if (y < minY) minY = y;
                if (y > maxY) maxY = y;
              }
            }
          }

          ctx.putImageData(imgData, 0, 0);

          // Auto-crop excess transparent margins around signature
          if (hasInk && maxX > minX && maxY > minY) {
            const pad = 12;
            const cropX = Math.max(0, minX - pad);
            const cropY = Math.max(0, minY - pad);
            const cropW = Math.min(width - cropX, (maxX - minX + 1) + pad * 2);
            const cropH = Math.min(height - cropY, (maxY - minY + 1) + pad * 2);
            const cropped = document.createElement('canvas');
            cropped.width = cropW;
            cropped.height = cropH;
            cropped.getContext('2d').drawImage(canvas, cropX, cropY, cropW, cropH, 0, 0, cropW, cropH);
            resolve(cropped.toDataURL('image/png'));
            return;
          }

          resolve(canvas.toDataURL('image/png'));
        };
        img.src = String(reader.result);
      };
      reader.readAsDataURL(file);
    });
  }

  fileInputs.forEach((input) => {
    input.addEventListener('change', async () => {
      const file = input.files?.[0];
      const wrap = input.closest('[data-signature-wrap]') || input.closest('form');
      const hiddenInput = wrap?.querySelector('input[data-signature-data]');
      const previewImg = wrap?.querySelector('img[data-signature-preview]');
      const previewEmpty = wrap?.querySelector('[data-signature-empty]');

      if (!file) {
        if (hiddenInput) hiddenInput.value = '';
        return;
      }

      try {
        const dataUrl = await convertToTransparentPng(file);
        if (hiddenInput) hiddenInput.value = dataUrl;
        if (previewImg) {
          previewImg.src = dataUrl;
          previewImg.hidden = false;
        }
        if (previewEmpty) {
          previewEmpty.hidden = true;
        }
      } catch (_err) {
        if (hiddenInput) hiddenInput.value = '';
      }
    });
  });
})();
