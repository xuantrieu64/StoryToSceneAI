import type { ButtonHTMLAttributes } from 'react'
import { cn } from '@/lib/utils'
import { adminButton, type AdminButtonVariants } from './button-variants'

type ButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & AdminButtonVariants

export function Button({ className, variant, size, type = 'button', ...props }: ButtonProps) {
  return <button type={type} className={cn(adminButton({ variant, size }), className)} {...props} />
}
