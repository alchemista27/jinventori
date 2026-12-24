export const DELIVERY_STATUSES = [
  { value: 'assigned', label: 'Menunggu Muat', badge: 'bg-amber-100 text-amber-800 border-amber-200' },
  { value: 'loaded', label: 'Dimuat (Hold)', badge: 'bg-blue-100 text-blue-800 border-blue-200' },
  { value: 'in_transit', label: 'Dalam Perjalanan', badge: 'bg-teal-100 text-teal-800 border-teal-200' },
  { value: 'delivered', label: 'Terkirim', badge: 'bg-green-100 text-green-800 border-green-200' },
  { value: 'cancelled', label: 'Dibatalkan', badge: 'bg-red-100 text-red-800 border-red-200' },
]

export const statusMeta = (status) => {
  return (
    DELIVERY_STATUSES.find((s) => s.value === status) || {
      value: status,
      label: status || '-',
      badge: 'bg-gray-100 text-gray-800 border-gray-200',
    }
  )
}

export const formatDateTime = (value) => {
  if (!value) return '-'
  return new Date(value).toLocaleString('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}

export const compressImage = (file, maxDimension = 1280, quality = 0.8) => {
  return new Promise((resolve, reject) => {
    const reader = new FileReader()
    reader.onerror = () => reject(new Error('Gagal membaca file gambar.'))
    reader.onload = (e) => {
      const img = new Image()
      img.onerror = () => reject(new Error('File bukan gambar yang valid.'))
      img.onload = () => {
        let { width, height } = img
        if (width > maxDimension || height > maxDimension) {
          if (width >= height) {
            height = Math.round((height * maxDimension) / width)
            width = maxDimension
          } else {
            width = Math.round((width * maxDimension) / height)
            height = maxDimension
          }
        }
        const canvas = document.createElement('canvas')
        canvas.width = width
        canvas.height = height
        const ctx = canvas.getContext('2d')
        ctx.drawImage(img, 0, 0, width, height)
        canvas.toBlob(
          (blob) => {
            if (!blob) {
              reject(new Error('Gagal mengompresi gambar.'))
              return
            }
            const name = (file.name || 'bukti.jpg').replace(/\.[^.]+$/, '') + '.jpg'
            resolve(new File([blob], name, { type: 'image/jpeg' }))
          },
          'image/jpeg',
          quality
        )
      }
      img.src = e.target.result
    }
    reader.readAsDataURL(file)
  })
}
