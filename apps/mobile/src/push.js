// Push notifications (Expo). After sign-in we ask permission, get this phone's Expo push token and send it
// to the API (POST /push/register); on sign-out we take it back (POST /push/unregister).
import { Platform } from 'react-native';
import * as Notifications from 'expo-notifications';
import * as Device from 'expo-device';
import * as SecureStore from 'expo-secure-store';
import Constants from 'expo-constants';
import { call } from './api';

const STORE = 'atc_push_token';

// Show alerts while the app is open too.
if (Platform.OS !== 'web') {
  Notifications.setNotificationHandler({
    handleNotification: async () => ({ shouldShowAlert: true, shouldPlaySound: true, shouldSetBadge: false }),
  });
}

function projectId() {
  const c = Constants.expoConfig || {};
  return (c.extra && c.extra.eas && c.extra.eas.projectId) || (Constants.easConfig && Constants.easConfig.projectId) || undefined;
}

// who: { t } for a traveler (the email link's token); nothing for company staff and drivers (their key is sent).
export async function registerForPush(who = {}) {
  if (Platform.OS === 'web' || !Device.isDevice) return null; // simulators and the web get no push
  try {
    if (Platform.OS === 'android') {
      await Notifications.setNotificationChannelAsync('default', {
        name: 'Rides and bookings',
        importance: Notifications.AndroidImportance.MAX,
        vibrationPattern: [0, 250, 250, 250],
      });
    }
    let { status } = await Notifications.getPermissionsAsync();
    if (status !== 'granted') {
      status = (await Notifications.requestPermissionsAsync()).status;
    }
    if (status !== 'granted') return null;
    const token = (await Notifications.getExpoPushTokenAsync({ projectId: projectId() })).data;
    const body = { token, platform: Platform.OS };
    if (who.t) body.t = who.t;
    await call('POST', '/push/register', body, { anonymous: !!who.t });
    await SecureStore.setItemAsync(STORE, token);
    return token;
  } catch (e) {
    return null; // alerts are a bonus: never block sign-in
  }
}

export async function unregisterPush() {
  try {
    const token = await SecureStore.getItemAsync(STORE);
    if (token) {
      await call('POST', '/push/unregister', { token }, { anonymous: true });
      await SecureStore.deleteItemAsync(STORE);
    }
  } catch (e) {}
}

// Tapping a notification: hand its data ({ kind, number, leg, role }) to onOpen. Also the tap that opened the app.
export function listenForTaps(onOpen) {
  if (Platform.OS === 'web') return () => {};
  // The tap that opened the app is kept by the system: handle each one once.
  Notifications.getLastNotificationResponseAsync()
    .then(async (r) => {
      if (!r || !r.notification) return;
      const id = r.notification.request.identifier;
      if (id && (await SecureStore.getItemAsync('atc_push_last')) === id) return;
      if (id) await SecureStore.setItemAsync('atc_push_last', id);
      onOpen(r.notification.request.content.data || {});
    })
    .catch(() => {});
  const sub = Notifications.addNotificationResponseReceivedListener((r) => {
    const id = r.notification.request.identifier;
    if (id) SecureStore.setItemAsync('atc_push_last', id).catch(() => {});
    onOpen(r.notification.request.content.data || {});
  });
  return () => sub.remove();
}
