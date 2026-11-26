/**
 * WebAuthn (passkey) yordamchilari. Server options'ni JSON (base64url) ko'rinishida beradi;
 * brauzer API'si esa ArrayBuffer talab qiladi. Yangi brauzerlarda tayyor `parse*FromJSON` / `toJSON`
 * ishlatiladi, eskilarida — qo'lda o'giriladi.
 */

type Json = Record<string, unknown>

export function passkeysSupported(): boolean {
  return typeof window !== 'undefined' && window.isSecureContext && typeof window.PublicKeyCredential === 'function'
}

function fromB64url(value: string): ArrayBuffer {
  const b64 = value.replace(/-/g, '+').replace(/_/g, '/').padEnd(Math.ceil(value.length / 4) * 4, '=')
  const bin = atob(b64)
  const bytes = new Uint8Array(bin.length)
  for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i)
  return bytes.buffer
}

function toB64url(buffer: ArrayBuffer | null | undefined): string | undefined {
  if (!buffer) return undefined
  const bytes = new Uint8Array(buffer)
  let bin = ''
  for (const b of bytes) bin += String.fromCharCode(b)
  return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '')
}

interface DescriptorJson { id: string; type: string; transports?: string[] }

const descriptors = (list: unknown): PublicKeyCredentialDescriptor[] =>
  ((list as DescriptorJson[] | undefined) ?? []).map((d) => ({
    id: fromB64url(d.id),
    type: 'public-key',
    transports: d.transports as AuthenticatorTransport[] | undefined,
  }))

type StaticPkc = typeof PublicKeyCredential & {
  parseCreationOptionsFromJSON?: (o: Json) => PublicKeyCredentialCreationOptions
  parseRequestOptionsFromJSON?: (o: Json) => PublicKeyCredentialRequestOptions
}

function creationOptions(json: Json): PublicKeyCredentialCreationOptions {
  const native = (PublicKeyCredential as StaticPkc).parseCreationOptionsFromJSON
  if (native) return native(json)
  const user = json.user as { id: string; name: string; displayName: string }
  return {
    ...(json as unknown as PublicKeyCredentialCreationOptions),
    challenge: fromB64url(json.challenge as string),
    user: { ...user, id: fromB64url(user.id) },
    excludeCredentials: descriptors(json.excludeCredentials),
  }
}

function requestOptions(json: Json): PublicKeyCredentialRequestOptions {
  const native = (PublicKeyCredential as StaticPkc).parseRequestOptionsFromJSON
  if (native) return native(json)
  return {
    ...(json as unknown as PublicKeyCredentialRequestOptions),
    challenge: fromB64url(json.challenge as string),
    allowCredentials: descriptors(json.allowCredentials),
  }
}

function credentialJson(cred: PublicKeyCredential): Json {
  // Eski brauzerlarda toJSON yo'q (tip esa uni har doim bor deb hisoblaydi).
  const withToJson = cred as unknown as { toJSON?: () => unknown }
  if (typeof withToJson.toJSON === 'function') return withToJson.toJSON() as Json

  const r = cred.response as AuthenticatorAttestationResponse & AuthenticatorAssertionResponse
  const response: Json = { clientDataJSON: toB64url(r.clientDataJSON) }
  if ('attestationObject' in r && r.attestationObject) {
    response.attestationObject = toB64url(r.attestationObject)
    response.transports = typeof r.getTransports === 'function' ? r.getTransports() : []
  } else {
    response.authenticatorData = toB64url(r.authenticatorData)
    response.signature = toB64url(r.signature)
    response.userHandle = toB64url(r.userHandle)
  }
  return {
    id: cred.id,
    rawId: toB64url(cred.rawId),
    type: cred.type,
    authenticatorAttachment: cred.authenticatorAttachment ?? undefined,
    clientExtensionResults: cred.getClientExtensionResults(),
    response,
  }
}

export async function createPasskey(options: Json): Promise<Json> {
  const cred = await navigator.credentials.create({ publicKey: creationOptions(options) })
  if (!cred) throw new Error('Passkey yaratilmadi.')
  return credentialJson(cred as PublicKeyCredential)
}

export async function getPasskey(options: Json): Promise<Json> {
  const cred = await navigator.credentials.get({ publicKey: requestOptions(options) })
  if (!cred) throw new Error('Passkey tanlanmadi.')
  return credentialJson(cred as PublicKeyCredential)
}

/** Brauzer xatolarini foydalanuvchiga tushunarli matnga aylantiradi. */
export function passkeyErrorMessage(error: unknown): string | null {
  if (error instanceof DOMException) {
    if (error.name === 'NotAllowedError' || error.name === 'AbortError') return null // foydalanuvchi bekor qildi yoki vaqt tugadi
    if (error.name === 'InvalidStateError') return "Bu qurilmadagi passkey allaqachon qo'shilgan."
    if (error.name === 'SecurityError') return 'Passkey faqat xavfsiz (https) manzilda ishlaydi.'
    return 'Qurilma passkeyni qo\'llab-quvvatlamadi.'
  }
  return error instanceof Error ? error.message : 'Noma\'lum xato.'
}
