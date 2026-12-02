// The Airport Transportation API (/wp-json/atc/api/v1). The app keeps its key in the phone's secure storage.
import * as SecureStore from 'expo-secure-store';
import Constants from 'expo-constants';

export const BASE =
  (Constants.expoConfig && Constants.expoConfig.extra && Constants.expoConfig.extra.apiBase) ||
  'https://airporttransportation.com/wp-json/atc/api/v1';

const KEY = 'atc_api_key';
const LINK = 'atc_traveler_token';

export async function getKey() {
  try { return await SecureStore.getItemAsync(KEY); } catch (e) { return null; }
}
export async function setKey(k) {
  try { k ? await SecureStore.setItemAsync(KEY, k) : await SecureStore.deleteItemAsync(KEY); } catch (e) {}
}
export async function getTravelerToken() {
  try { return await SecureStore.getItemAsync(LINK); } catch (e) { return null; }
}
export async function setTravelerToken(t) {
  try { t ? await SecureStore.setItemAsync(LINK, t) : await SecureStore.deleteItemAsync(LINK); } catch (e) {}
}

export async function call(method, path, body, opts = {}) {
  const headers = { Accept: 'application/json' };
  if (body !== undefined) headers['Content-Type'] = 'application/json';
  if (!opts.anonymous) {
    const k = await getKey();
    if (k) headers.Authorization = 'Bearer ' + k;
  }
  const res = await fetch(BASE + path, { method, headers, body: body !== undefined ? JSON.stringify(body) : undefined });
  let data = {};
  try { data = await res.json(); } catch (e) {}
  if (!res.ok) {
    const err = new Error((data && data.message) || 'Something went wrong (' + res.status + ').');
    err.status = res.status;
    throw err;
  }
  return data;
}

// "https://airporttransportation.com/my-bookings/?t=…" or "airporttransportation://my-bookings?t=…" → the token.
export function tokenFromLink(text) {
  const m = String(text || '').match(/[?&]t=([A-Za-z0-9_-]+)/);
  return m ? m[1] : '';
}
