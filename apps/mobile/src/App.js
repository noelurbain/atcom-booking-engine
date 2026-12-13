import React, { useEffect, useState, useCallback } from 'react';
import {
  View, Text, TextInput, Pressable, ScrollView, FlatList, ActivityIndicator, Alert, Linking,
  RefreshControl, StyleSheet, useColorScheme, Modal, Platform,
} from 'react-native';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';
import { StatusBar } from 'expo-status-bar';
import * as ExpoLinking from 'expo-linking';
import { call, getKey, setKey, getTravelerToken, setTravelerToken, tokenFromLink } from './api';

const LIGHT = { bg: '#F6F4F0', card: '#FFFFFF', ink: '#15171C', muted: '#6D6D71', line: '#E3DFD8', accent: '#FBA53E', good: '#1E6B3A', warn: '#9A5605', bad: '#B3261E' };
const DARK = { bg: '#121316', card: '#1C1E22', ink: '#F2F0EC', muted: '#A3A19C', line: '#2C2F35', accent: '#FBA53E', good: '#7BD39A', warn: '#F2B36B', bad: '#F2867E' };

function useTheme() { return useColorScheme() === 'dark' ? DARK : LIGHT; }

function Button({ title, onPress, kind = 'accent', disabled }) {
  const c = useTheme();
  const bg = kind === 'accent' ? c.accent : kind === 'danger' ? c.bad : c.card;
  const fg = kind === 'accent' ? '#15171C' : kind === 'danger' ? '#FFFFFF' : c.ink;
  return (
    <Pressable onPress={onPress} disabled={disabled} style={({ pressed }) => [s.btn, { backgroundColor: bg, borderColor: kind === 'plain' ? c.line : bg, opacity: disabled ? 0.5 : pressed ? 0.8 : 1 }]}>
      <Text style={[s.btnText, { color: fg }]}>{title}</Text>
    </Pressable>
  );
}

function Field(props) {
  const c = useTheme();
  return <TextInput placeholderTextColor={c.muted} {...props} style={[s.input, { borderColor: c.line, color: c.ink, backgroundColor: c.card }, props.style]} />;
}

/* ---------- Start ---------- */

function Start({ go }) {
  const c = useTheme();
  return (
    <ScrollView contentContainerStyle={s.pad}>
      <Text style={[s.brand, { color: c.ink }]}>Airport Transportation</Text>
      <Text style={[s.lead, { color: c.muted }]}>Private airport transfers, booked before you land.</Text>
      <View style={[s.card, { backgroundColor: c.card, borderColor: c.line }]}>
        <Text style={[s.h2, { color: c.ink }]}>I'm traveling</Text>
        <Text style={[s.p, { color: c.muted }]}>See your bookings, your meeting point and your driver.</Text>
        <Button title="My bookings" onPress={() => go('traveler')} />
      </View>
      <View style={[s.card, { backgroundColor: c.card, borderColor: c.line }]}>
        <Text style={[s.h2, { color: c.ink }]}>I'm a transport company</Text>
        <Text style={[s.p, { color: c.muted }]}>Confirm rides, assign drivers and close rides from your phone.</Text>
        <Button title="Sign in" kind="plain" onPress={() => go('login')} />
      </View>
      <View style={[s.row, { justifyContent: 'center', gap: 20, marginTop: 8 }]}>
        <Pressable onPress={() => Linking.openURL('https://airporttransportation.com/privacy-policy/')}><Text style={[s.small, { color: c.muted }]}>Privacy policy</Text></Pressable>
        <Pressable onPress={() => Linking.openURL('https://airporttransportation.com/delete-account/')}><Text style={[s.small, { color: c.muted }]}>Delete my data</Text></Pressable>
        <Pressable onPress={() => Linking.openURL('https://airporttransportation.com/')}><Text style={[s.small, { color: c.muted }]}>Website</Text></Pressable>
      </View>
    </ScrollView>
  );
}

/* ---------- Traveler ---------- */

function Traveler({ back, initialToken }) {
  const c = useTheme();
  const [email, setEmail] = useState('');
  const [link, setLink] = useState('');
  const [token, setToken] = useState(initialToken || null);
  const [sent, setSent] = useState(false);
  const [busy, setBusy] = useState(false);
  const [data, setData] = useState(null);
  const [err, setErr] = useState('');

  const load = useCallback(async (t) => {
    setBusy(true); setErr('');
    try {
      const d = await call('GET', '/traveler/bookings?t=' + encodeURIComponent(t), undefined, { anonymous: true });
      setData(d); setToken(t); await setTravelerToken(t);
    } catch (e) {
      setErr(e.message); setData(null); await setTravelerToken(null); setToken(null);
    }
    setBusy(false);
  }, []);

  useEffect(() => {
    (async () => {
      const t = initialToken || (await getTravelerToken());
      if (t) load(t);
    })();
  }, [initialToken, load]);

  if (data) {
    return (
      <FlatList
        contentContainerStyle={s.pad}
        data={data.bookings}
        keyExtractor={(b) => b.number}
        refreshControl={<RefreshControl refreshing={busy} onRefresh={() => load(token)} />}
        ListHeaderComponent={
          <View>
            <Pressable onPress={back}><Text style={[s.link, { color: c.muted }]}>‹ Start</Text></Pressable>
            <Text style={[s.h1, { color: c.ink }]}>My bookings</Text>
            <Text style={[s.p, { color: c.muted }]}>{data.email}</Text>
          </View>
        }
        ListEmptyComponent={<Text style={[s.p, { color: c.muted }]}>No bookings with this email yet.</Text>}
        renderItem={({ item: b }) => (
          <Pressable onPress={() => Linking.openURL(b.url)} style={[s.card, { backgroundColor: c.card, borderColor: c.line }]}>
            <Text style={[s.h2, { color: c.ink }]}>{b.route}</Text>
            <Text style={[s.p, { color: c.muted }]}>{b.when} · {b.vehicle}</Text>
            <View style={s.row}>
              <Text style={[s.tag, { color: b.status === 'cancelled' ? c.bad : c.good }]}>{b.status === 'confirmed' ? 'Confirmed' : b.status === 'completed' ? 'Completed' : 'Cancelled'}</Text>
              <Text style={[s.p, { color: c.ink }]}>{b.number} · {b.total}</Text>
            </View>
            <Text style={[s.link, { color: c.accent }]}>Open booking ›</Text>
          </Pressable>
        )}
        ListFooterComponent={<View style={{ marginTop: 16 }}><Button title="Sign out" kind="plain" onPress={async () => { await setTravelerToken(null); setData(null); setToken(null); back(); }} /></View>}
      />
    );
  }

  return (
    <ScrollView contentContainerStyle={s.pad} keyboardShouldPersistTaps="handled">
      <Pressable onPress={back}><Text style={[s.link, { color: c.muted }]}>‹ Back</Text></Pressable>
      <Text style={[s.h1, { color: c.ink }]}>My bookings</Text>
      <Text style={[s.p, { color: c.muted }]}>Type the email you booked with. We send you a link to every booking made with it. No password.</Text>
      <Field value={email} onChangeText={setEmail} placeholder="you@email.com" keyboardType="email-address" autoCapitalize="none" autoComplete="email" />
      <Button title={busy ? 'Sending…' : 'Email me the link'} disabled={busy || !email} onPress={async () => {
        setBusy(true); setErr('');
        try { await call('POST', '/auth/traveler-link', { email }, { anonymous: true }); setSent(true); } catch (e) { setErr(e.message); }
        setBusy(false);
      }} />
      {sent ? <Text style={[s.p, { color: c.good }]}>If we have bookings with that email, the link is on its way. Open it on this phone, or paste it below.</Text> : null}
      <Text style={[s.label, { color: c.muted }]}>Link from the email</Text>
      <Field value={link} onChangeText={setLink} placeholder="https://airporttransportation.com/my-bookings/?t=…" autoCapitalize="none" />
      <Button title="Open my bookings" kind="plain" disabled={!tokenFromLink(link)} onPress={() => load(tokenFromLink(link))} />
      {busy ? <ActivityIndicator style={{ marginTop: 16 }} /> : null}
      {err ? <Text style={[s.p, { color: c.bad }]}>{err}</Text> : null}
    </ScrollView>
  );
}

/* ---------- Company sign-in ---------- */

function Login({ back, done }) {
  const c = useTheme();
  const [email, setEmail] = useState('');
  const [pw, setPw] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  return (
    <ScrollView contentContainerStyle={s.pad} keyboardShouldPersistTaps="handled">
      <Pressable onPress={back}><Text style={[s.link, { color: c.muted }]}>‹ Back</Text></Pressable>
      <Text style={[s.h1, { color: c.ink }]}>Sign in</Text>
      <Text style={[s.p, { color: c.muted }]}>Use the email and password of your provider portal.</Text>
      <Field value={email} onChangeText={setEmail} placeholder="Email" keyboardType="email-address" autoCapitalize="none" autoComplete="email" />
      <Field value={pw} onChangeText={setPw} placeholder="Password" secureTextEntry autoComplete="password" />
      <Button title={busy ? 'Signing in…' : 'Sign in'} disabled={busy || !email || !pw} onPress={async () => {
        setBusy(true); setErr('');
        try {
          const r = await call('POST', '/auth/login', { email, password: pw, device: Platform.OS }, { anonymous: true });
          await setKey(r.key);
          done();
        } catch (e) { setErr(e.message); }
        setBusy(false);
      }} />
      {err ? <Text style={[s.p, { color: c.bad }]}>{err}</Text> : null}
    </ScrollView>
  );
}

/* ---------- Company home: rides ---------- */

const FILTERS = [['action', 'To confirm'], ['next', 'Next 24 h'], ['upcoming', 'Upcoming'], ['past', 'Past']];

function Company({ signOut }) {
  const c = useTheme();
  const [me, setMe] = useState(null);
  const [filter, setFilter] = useState('next');
  const [list, setList] = useState(null);
  const [counts, setCounts] = useState({});
  const [busy, setBusy] = useState(false);
  const [open, setOpen] = useState(null);
  const [drivers, setDrivers] = useState([]);
  const [vehicles, setVehicles] = useState([]);

  const load = useCallback(async (f) => {
    setBusy(true);
    try {
      const r = await call('GET', '/bookings?filter=' + f);
      setList(r.rows);
      const n = {}; (r.filters || []).forEach((x) => { n[x.key] = x.count; }); setCounts(n);
    } catch (e) {
      if (e.status === 401 || e.status === 403) { await setKey(null); signOut(); return; }
      Alert.alert('Could not load rides', e.message);
    }
    setBusy(false);
  }, [signOut]);

  useEffect(() => {
    (async () => {
      try {
        setMe(await call('GET', '/me'));
        const d = await call('GET', '/drivers'); setDrivers(d.drivers || []);
        const v = await call('GET', '/vehicles'); setVehicles(v.vehicles || []);
      } catch (e) { /* shown by the list */ }
    })();
  }, []);
  useEffect(() => { load(filter); }, [filter, load]);

  async function act(ride, action, body, ok) {
    try { await call('POST', '/rides/' + ride.leg + '/' + action, body || {}); setOpen(null); load(filter); if (ok) Alert.alert(ok); }
    catch (e) { Alert.alert('Not done', e.message); }
  }

  // Driver and vehicle: the sheet stays open until both are picked, and shows what is picked.
  async function pick(kind, id) {
    const next = { ...open, [kind]: id };
    try {
      await call('POST', '/rides/' + open.leg + '/assign', { driver_id: next.driver_id || 0, vehicle_id: next.vehicle_id || 0 });
      if (next.needs_ack) { next.needs_ack = false; next.status = 'Confirmed'; }
      const completes = !(open.driver_id && open.vehicle_id) && next.driver_id && next.vehicle_id; // close only when this pick completes the pair
      if (completes) { setOpen(null); load(filter); Alert.alert('Driver and vehicle assigned', 'The traveler can see them in their booking.'); }
      else { setOpen(next); load(filter); }
    } catch (e) { Alert.alert('Not done', e.message); }
  }
  const driverName = (id) => (drivers.find((d) => d.id === id) || {}).name || '';
  const vehicleName = (id) => { const v = vehicles.find((x) => x.id === id); return v ? (v.model || v.category) + (v.plate ? ' · ' + v.plate : '') : ''; };

  return (
    <View style={{ flex: 1 }}>
      <View style={[s.top, { borderColor: c.line }]}>
        <Text style={[s.h2, { color: c.ink, flex: 1 }]} numberOfLines={1}>{me && me.company ? me.company.name : 'Your rides'}</Text>
        <Pressable onPress={async () => { try { await call('POST', '/auth/logout'); } catch (e) {} await setKey(null); signOut(); }}><Text style={[s.link, { color: c.muted }]}>Sign out</Text></Pressable>
      </View>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ flexGrow: 0 }} contentContainerStyle={{ paddingHorizontal: 16, paddingVertical: 8, gap: 8 }}>
        {FILTERS.map(([k, label]) => (
          <Pressable key={k} onPress={() => setFilter(k)} style={[s.chip, { borderColor: filter === k ? c.accent : c.line, backgroundColor: filter === k ? c.accent : c.card }]}>
            <Text style={{ color: filter === k ? '#15171C' : c.ink, fontWeight: '700' }}>{label}{counts[k] ? ' · ' + counts[k] : ''}</Text>
          </Pressable>
        ))}
      </ScrollView>
      <FlatList
        data={list || []}
        keyExtractor={(r) => String(r.leg)}
        contentContainerStyle={{ padding: 16, paddingTop: 4 }}
        refreshControl={<RefreshControl refreshing={busy} onRefresh={() => load(filter)} />}
        ListEmptyComponent={list ? <Text style={[s.p, { color: c.muted }]}>Nothing here.</Text> : <ActivityIndicator />}
        renderItem={({ item: r }) => (
          <Pressable onPress={() => setOpen(r)} style={[s.card, { backgroundColor: c.card, borderColor: r.needs_ack ? c.accent : c.line }]}>
            <View style={s.row}>
              <Text style={[s.time, { color: c.ink }]}>{r.day} · {r.time}</Text>
              <Text style={[s.tag, { color: r.needs_ack ? c.warn : c.good }]}>{r.status}</Text>
            </View>
            <Text style={[s.p, { color: c.ink }]}>{r.from} → {r.to}</Text>
            <Text style={[s.small, { color: c.muted }]}>{r.direction} · {r.flight} · {r.traveler} · {r.pax} pax · {r.bags} bags · {r.vehicle}</Text>
            {r.driver_id || r.vehicle_id ? (
              <Text style={[s.small, { color: c.ink, marginTop: 4 }]}>{[driverName(r.driver_id), vehicleName(r.vehicle_id)].filter(Boolean).join(' · ')}</Text>
            ) : (r.leg_status === 'new' || r.leg_status === 'accepted') ? (
              <Text style={[s.small, { color: c.warn, marginTop: 4 }]}>No driver or vehicle yet</Text>
            ) : null}
          </Pressable>
        )}
      />
      <Modal visible={!!open} animationType="slide" onRequestClose={() => setOpen(null)} presentationStyle="pageSheet">
        {open ? (
          <SafeAreaView style={{ flex: 1, backgroundColor: c.bg }}>
            <ScrollView contentContainerStyle={s.pad}>
              <Pressable onPress={() => setOpen(null)}><Text style={[s.link, { color: c.muted }]}>Close</Text></Pressable>
              <Text style={[s.h1, { color: c.ink }]}>{open.day} · {open.time}</Text>
              <Text style={[s.p, { color: c.ink }]}>{open.from} → {open.to}</Text>
              <Text style={[s.small, { color: c.muted }]}>{open.number} · {open.direction} · {open.flight} · {open.traveler} · {open.pax} pax · {open.bags} bags · {open.vehicle}</Text>
              {open.needs_ack ? <Button title="Confirm this ride" onPress={() => act(open, 'confirm', {}, 'Confirmed. The traveler is told.')} /> : null}
              <Text style={[s.label, { color: c.muted }]}>Driver{open.driver_id ? ': ' + driverName(open.driver_id) : ''}</Text>
              <View style={s.wrap}>
                {drivers.map((d) => <Button key={d.id} kind={open.driver_id === d.id ? 'accent' : 'plain'} title={(open.driver_id === d.id ? '✓ ' : '') + d.name} onPress={() => pick('driver_id', d.id)} />)}
                {!drivers.length ? <Text style={[s.small, { color: c.muted }]}>Add drivers in your portal.</Text> : null}
              </View>
              <Text style={[s.label, { color: c.muted }]}>Vehicle{open.vehicle_id ? ': ' + vehicleName(open.vehicle_id) : ''}</Text>
              <View style={s.wrap}>
                {vehicles.map((v) => <Button key={v.id} kind={open.vehicle_id === v.id ? 'accent' : 'plain'} title={(open.vehicle_id === v.id ? '✓ ' : '') + (v.model || v.category) + (v.plate ? ' · ' + v.plate : '')} onPress={() => pick('vehicle_id', v.id)} />)}
                {!vehicles.length ? <Text style={[s.small, { color: c.muted }]}>Add vehicles in your portal.</Text> : null}
              </View>
              {open.can_finish ? <CodeBox onDone={(code) => act(open, 'complete', { code }, 'Ride completed.')} /> : null}
              {open.can_noshow ? <Button title="Traveler didn't show up" kind="plain" onPress={() => Alert.alert('No-show', 'Report that the traveler did not show up?', [{ text: 'Cancel' }, { text: 'Report', onPress: () => act(open, 'no-show', { note: 'Reported from the app' }, 'Reported. We check it with the traveler.') }])} /> : null}
              {open.can_decline ? <Button title="Can't do this ride" kind="danger" onPress={() => Alert.alert('Decline', 'Tell us you can\'t do this ride?', [{ text: 'Cancel' }, { text: 'Decline', style: 'destructive', onPress: () => act(open, 'decline', { reason: 'From the app' }, 'Done. We find another driver.') }])} /> : null}
              <Text style={[s.small, { color: c.muted, marginTop: 16 }]}>Can't do this ride or something changed? Write to hello@airporttransportation.com or WhatsApp +1 786 943 8732.</Text>
            </ScrollView>
          </SafeAreaView>
        ) : null}
      </Modal>
    </View>
  );
}

function CodeBox({ onDone }) {
  const c = useTheme();
  const [code, setCode] = useState('');
  return (
    <View style={{ marginTop: 16 }}>
      <Text style={[s.label, { color: c.muted }]}>Finish the ride with the traveler's code</Text>
      <Field value={code} onChangeText={setCode} placeholder="Service code" autoCapitalize="characters" />
      <Button title="Ride completed" disabled={!code} onPress={() => onDone(code.trim())} />
    </View>
  );
}

/* ---------- App ---------- */

export default function App() {
  const c = useTheme();
  const [screen, setScreen] = useState('loading');
  const [linkToken, setLinkToken] = useState(null);

  useEffect(() => {
    (async () => {
      const url = await ExpoLinking.getInitialURL();
      const t = tokenFromLink(url);
      if (t) { setLinkToken(t); setScreen('traveler'); return; }
      if (await getKey()) { setScreen('company'); return; }
      if (await getTravelerToken()) { setScreen('traveler'); return; }
      setScreen('start');
    })();
    const sub = ExpoLinking.addEventListener('url', ({ url }) => {
      const t = tokenFromLink(url);
      if (t) { setLinkToken(t); setScreen('traveler'); }
    });
    return () => sub.remove();
  }, []);

  return (
    <SafeAreaProvider>
      <SafeAreaView style={{ flex: 1, backgroundColor: c.bg }}>
        <StatusBar style="auto" />
        {screen === 'loading' ? <ActivityIndicator style={{ marginTop: 80 }} /> : null}
        {screen === 'start' ? <Start go={setScreen} /> : null}
        {screen === 'traveler' ? <Traveler back={() => { setLinkToken(null); setScreen('start'); }} initialToken={linkToken} /> : null}
        {screen === 'login' ? <Login back={() => setScreen('start')} done={() => setScreen('company')} /> : null}
        {screen === 'company' ? <Company signOut={() => setScreen('start')} /> : null}
      </SafeAreaView>
    </SafeAreaProvider>
  );
}

const s = StyleSheet.create({
  pad: { padding: 16, paddingBottom: 48 },
  brand: { fontSize: 26, fontWeight: '800', marginTop: 24 },
  lead: { fontSize: 16, marginTop: 6, marginBottom: 20 },
  h1: { fontSize: 24, fontWeight: '800', marginTop: 12, marginBottom: 6 },
  h2: { fontSize: 18, fontWeight: '800', marginBottom: 4 },
  p: { fontSize: 15, lineHeight: 21, marginVertical: 4 },
  small: { fontSize: 13, lineHeight: 18, marginTop: 4 },
  label: { fontSize: 12, fontWeight: '800', textTransform: 'uppercase', letterSpacing: 0.5, marginTop: 18, marginBottom: 6 },
  link: { fontSize: 15, fontWeight: '700', marginTop: 8 },
  card: { borderWidth: 1, borderRadius: 14, padding: 14, marginBottom: 12 },
  btn: { borderWidth: 1, borderRadius: 12, paddingVertical: 13, paddingHorizontal: 16, alignItems: 'center', marginTop: 10 },
  btnText: { fontSize: 16, fontWeight: '800' },
  input: { borderWidth: 1, borderRadius: 12, paddingHorizontal: 14, paddingVertical: 12, fontSize: 16, marginTop: 10 },
  row: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  wrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  time: { fontSize: 17, fontWeight: '800' },
  tag: { fontSize: 13, fontWeight: '800' },
  chip: { borderWidth: 1, borderRadius: 999, paddingVertical: 8, paddingHorizontal: 14 },
  top: { flexDirection: 'row', alignItems: 'center', paddingHorizontal: 16, paddingVertical: 12, borderBottomWidth: 1 },
});
