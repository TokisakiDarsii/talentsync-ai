import Echo from 'laravel-echo'
import Pusher from 'pusher-js'
import { api } from '../api/client'

export function createEcho() {
  const key = import.meta.env.VITE_REVERB_APP_KEY
  const host = import.meta.env.VITE_REVERB_HOST
  const port = Number(import.meta.env.VITE_REVERB_PORT || 8080)
  const scheme = import.meta.env.VITE_REVERB_SCHEME || 'http'

  if (!key || !host) {
    return null
  }

  // Laravel Echo's Reverb connector uses the Pusher client.
  window.Pusher = Pusher

  return new Echo({
    broadcaster: 'reverb',
    key,
    wsHost: host,
    wsPort: port,
    wssPort: port,
    forceTLS: scheme === 'https',
    enabledTransports: ['ws', 'wss'],

    // Use Axios so the existing Sanctum session cookies are included.
    channelAuthorization: {
      customHandler: (params, callback) => {
        api.post('/broadcasting/auth', {
          socket_id: params.socketId,
          channel_name: params.channelName,
        })
          .then(({ data }) => callback(null, data))
          .catch((error) => {
            const authError = error instanceof Error
              ? error
              : new Error(error?.message || 'Private channel authorization failed.')

            callback(authError, null)
          })
      },
    },
  })
}
