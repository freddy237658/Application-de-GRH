import { z } from 'zod'

/** Même règle que le serveur (Password::defaults) : 10 caractères, au moins une lettre et un chiffre. */
export const newPassword = z
  .string()
  .min(10, '10 caractères minimum.')
  .max(255, '255 caractères maximum.')
  .regex(/[A-Za-z]/, 'Au moins une lettre.')
  .regex(/\d/, 'Au moins un chiffre.')

export const PASSWORD_HINT = 'Au moins 10 caractères, avec des lettres et des chiffres.'

export const samePasswords = <T extends { password: string; password_confirmation: string }>(v: T) =>
  v.password === v.password_confirmation
export const mismatch = { path: ['password_confirmation'], message: 'Les deux mots de passe diffèrent.' }
