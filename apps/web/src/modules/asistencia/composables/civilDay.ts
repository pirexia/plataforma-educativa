/** Fecha civil local `AAAA-MM-DD` de un instante (el centro y el dispositivo comparten día en el uso normal; el servidor decide). */
export function localCivilDay(now: Date = new Date()): string {
  const month = String(now.getMonth() + 1).padStart(2, '0')
  const day = String(now.getDate()).padStart(2, '0')

  return `${now.getFullYear()}-${month}-${day}`
}

/** `HH:MM` local de un instante. */
export function localTime(now: Date = new Date()): string {
  return `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`
}
