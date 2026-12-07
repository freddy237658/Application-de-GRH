import type { ButtonHTMLAttributes } from 'react'
import { Loader2 } from 'lucide-react'

type Props = ButtonHTMLAttributes<HTMLButtonElement> & { loading?: boolean }

export function Button({ loading, children, className = '', disabled, ...rest }: Props) {
  return (
    <button
      disabled={disabled || loading}
      className={`inline-flex w-full items-center justify-center gap-2 rounded-md bg-brand-900 px-4 py-2.5 font-medium text-white hover:bg-brand-700 disabled:opacity-60 ${className}`}
      {...rest}
    >
      {loading && <Loader2 className="size-4 animate-spin" aria-hidden />}
      {children}
    </button>
  )
}
