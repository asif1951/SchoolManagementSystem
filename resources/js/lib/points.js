// What the office writes, one point on each line; a number or a dash typed in front is taken off.
export const points = (text) => String(text ?? '')
    .split('\n')
    .map((line) => line.replace(/^\s*(?:[-•*]|[0-9০-৯]+\s*[.)।])\s*/, '').trim())
    .filter(Boolean)
