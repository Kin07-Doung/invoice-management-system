import { apiUrl } from '../lib/api'

const SIZES = { sm: 'h-7 w-7 text-[11px]', md: 'h-8 w-8 text-xs', lg: 'h-20 w-20 text-xl' } as const

/** A person's profile photo, or their initials in a coloured circle when there is no photo. */
export function Avatar({ name, url, size = 'md', className = '' }: { name?: string | null; url?: string | null; size?: keyof typeof SIZES; className?: string }) {
  const box = `${SIZES[size]} shrink-0 rounded-full ${className}`
  if (url) {
    return <img src={url.startsWith('blob:') ? url : apiUrl(url)} alt="" className={`${box} bg-slate-100 object-cover ring-1 ring-black/5`} />
  }
  return (
    <span className={`${box} inline-flex items-center justify-center bg-linear-to-br from-brand-500 to-brand-700 font-semibold text-white`} aria-hidden="true">
      {initials(name)}
    </span>
  )
}

export function initials(name?: string | null): string {
  return (name ?? '?').split(/\s+/).filter(Boolean).map((p) => p[0]).slice(0, 2).join('').toUpperCase() || '?'
}
