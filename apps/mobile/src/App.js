import React, { useEffect, useState, useCallback, useRef } from 'react';
import {
  View, Text, TextInput, Pressable, ScrollView, FlatList, ActivityIndicator, Alert, Linking,
  RefreshControl, StyleSheet, useColorScheme, Modal, Platform, Switch, AppState,
} from 'react-native';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';
import { StatusBar } from 'expo-status-bar';
import * as ExpoLinking from 'expo-linking';
import * as WebBrowser from 'expo-web-browser';
import { call, getKey, setKey, getRole, setRole, getTravelerToken, setTravelerToken, tokenFromLink, driverCodeFromLink } from './api';
import { registerForPush, unregisterPush, listenForTaps } from './push';

const LIGHT = { bg: '#F6F4F0', card: '#FFFFFF', ink: '#15171C', muted: '#6D6D71', line: '#E3DFD8', accent: '#FBA53E', good: '#1E6B3A', warn: '#9A5605', bad: '#B3261E' };
const DARK = { bg: '#121316', card: '#1C1E22', ink: '#F2F0EC', muted: '#A3A19C', line: '#2C2F35', accent: '#FBA53E', good: '#7BD39A', warn: '#F2B36B', bad: '#F2867E' };

const SITE = 'https://airporttransportation.com/';

// Our website in a window inside the app (Safari / Chrome underneath, so cards, Apple Pay, Google Pay and PayPal work).
async function openInApp(url) {
  try { await WebBrowser.openBrowserAsync(url, { controlsColor: '#9A5605', dismissButtonStyle: 'done', createTask: false }); }
  catch (e) { Linking.openURL(url); }
}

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
        <Text style={[s.p, { color: c.muted }]}>See your bookings and your driver, and save your details for next time.</Text>
        <Button title="Book a transfer" onPress={() => openInApp(SITE)} />
        <Button title="Sign in or create account" kind="plain" onPress={() => go('travelerlogin')} />
      </View>
      <View style={[s.card, { backgroundColor: c.card, borderColor: c.line }]}>
        <Text style={[s.h2, { color: c.ink }]}>I'm a transport company</Text>
        <Text style={[s.p, { color: c.muted }]}>Confirm rides, assign drivers and close rides from your phone.</Text>
        <Button title="Sign in" kind="plain" onPress={() => go('login')} />
      </View>
      <View style={[s.card, { backgroundColor: c.card, borderColor: c.line }]}>
        <Text style={[s.h2, { color: c.ink }]}>I'm a driver</Text>
        <Text style={[s.p, { color: c.muted }]}>Your company invites you by email. Open the link on this phone, or paste it here.</Text>
        <Button title="Driver sign-in" kind="plain" onPress={() => go('driverlink')} />
      </View>
      <View style={[s.row, { justifyContent: 'center', gap: 20, marginTop: 8 }]}>
        <Pressable onPress={() => Linking.openURL('https://airporttransportation.com/privacy-policy/')}><Text style={[s.small, { color: c.muted }]}>Privacy policy</Text></Pressable>
        <Pressable onPress={() => Linking.openURL('https://airporttransportation.com/delete-account/')}><Text style={[s.small, { color: c.muted }]}>Delete my data</Text></Pressable>
        <Pressable onPress={() => Linking.openURL('https://airporttransportation.com/')}><Text style={[s.small, { color: c.muted }]}>Website</Text></Pressable>
      </View>
    </ScrollView>
  );
}

/* ---------- Traveler: sign in or create an account (email code, no password) ---------- */

function TravelerSignIn({ back, done, linkToken }) {
  const c = useTheme();
  const [email, setEmail] = useState('');
  const [code, setCode] = useState('');
  const [sent, setSent] = useState(false);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');

  const enter = useCallback(async (body) => {
    setBusy(true); setErr('');
    try {
      const r = await call('POST', '/auth/traveler', { ...body, device: Platform.OS }, { anonymous: true });
      await setKey(r.key); await setRole('traveler'); await setTravelerToken(null);
      registerForPush();
      done();
      return;
    } catch (e) {
      if (body.t && e.status === 401) await setTravelerToken(null);
      setErr(e.message);
    }
    setBusy(false);
  }, [done]);

  // Opened from the My bookings email, or updated from version 1.0 while signed in: the link signs them in.
  useEffect(() => { if (linkToken) enter({ t: linkToken }); }, [linkToken, enter]);

  async function send() {
    setBusy(true); setErr('');
    try { await call('POST', '/auth/traveler-code', { email: email.trim() }, { anonymous: true }); setSent(true); setCode(''); } catch (e) { setErr(e.message); }
    setBusy(false);
  }

  return (
    <ScrollView contentContainerStyle={s.pad} keyboardShouldPersistTaps="handled">
      <Pressable onPress={back}><Text style={[s.link, { color: c.muted }]}>‹ Back</Text></Pressable>
      <Text style={[s.h1, { color: c.ink }]}>Sign in or create your account</Text>
      <Text style={[s.p, { color: c.muted }]}>Type your email and we send you a 6-digit code. No password. Use the email you book with, so you see your bookings here.</Text>
      <Field value={email} onChangeText={(v) => { setEmail(v); setSent(false); }} placeholder="you@email.com" accessibilityLabel="Email" keyboardType="email-address" autoCapitalize="none" autoCorrect={false} autoComplete="email" />
      {!sent ? <Button title={busy ? 'One moment…' : 'Send me a code'} disabled={busy || !email.trim()} onPress={send} /> : (
        <View>
          <Text style={[s.p, { color: c.good }]}>We sent a code to {email.trim()}. It works for 15 minutes. Check your spam folder too.</Text>
          <Field value={code} onChangeText={(v) => setCode(v.replace(/\D/g, '').slice(0, 6))} placeholder="6-digit code" accessibilityLabel="6-digit code" keyboardType="number-pad" textContentType="oneTimeCode" autoComplete="one-time-code" />
          <Button title={busy ? 'Signing in…' : 'Continue'} disabled={busy || code.length !== 6} onPress={() => enter({ email: email.trim(), code })} />
          <Pressable onPress={send} disabled={busy}><Text style={[s.link, { color: c.muted }]}>Send a new code</Text></Pressable>
        </View>
      )}
      {busy ? <ActivityIndicator style={{ marginTop: 16 }} /> : null}
      {err ? <Text style={[s.p, { color: c.bad }]}>{err}</Text> : null}
      <Text style={[s.small, { color: c.muted, marginTop: 16 }]}>
        By continuing you create an account if you don't have one. See our <Text style={{ textDecorationLine: 'underline' }} onPress={() => Linking.openURL('https://airporttransportation.com/privacy-policy/')}>privacy policy</Text>.
      </Text>
    </ScrollView>
  );
}

/* ---------- Traveler home: bookings, my details, people ---------- */

const TABS = [['bookings', 'Bookings'], ['details', 'My details'], ['people', 'Travelers']];

function Traveler({ signOut, focus }) {
  const c = useTheme();
  const [tab, setTab] = useState('bookings');
  const [me, setMe] = useState(null);
  const [data, setData] = useState(null);
  const [busy, setBusy] = useState(false);
  const [opening, setOpening] = useState(false);
  const away = useRef(false);

  const load = useCallback(async () => {
    setBusy(true);
    try {
      const [m, b] = await Promise.all([call('GET', '/traveler/me'), call('GET', '/traveler/my-bookings')]);
      setMe(m); setData(b);
    } catch (e) {
      if (e.status === 401 || e.status === 403) { await unregisterPush(); await setKey(null); await setRole(null); signOut(); return; }
      Alert.alert('Could not load your account', e.message);
    }
    setBusy(false);
  }, [signOut]);
  useEffect(() => { load(); }, [load]);
  useEffect(() => { if (focus) { setTab('bookings'); load(); } }, [focus, load]);

  // Back from the booking window (iPhone: it closes; Android: the app comes to the front): show the new booking.
  useEffect(() => {
    const sub = AppState.addEventListener('change', (st) => { if (st === 'active' && away.current) { away.current = false; load(); } });
    return () => sub.remove();
  }, [load]);
  async function visit(url) {
    away.current = true;
    await openInApp(url);
    if (Platform.OS === 'ios') { away.current = false; load(); }
  }

  // The website opens signed in, so the booking form is already filled in.
  async function book() {
    if (opening) return;
    setOpening(true);
    let url = SITE;
    try { url = (await call('POST', '/traveler/web-link')).url; } catch (e) {} // no session: they can still book
    setOpening(false);
    visit(url);
  }
  async function leave() {
    await unregisterPush();
    try { await call('POST', '/traveler/sign-out'); } catch (e) {}
    await setKey(null); await setRole(null); signOut();
  }
  async function remove() {
    try { await call('DELETE', '/traveler/me'); } catch (e) { Alert.alert('Not deleted', e.message); return; }
    await unregisterPush(); await setKey(null); await setRole(null); signOut();
    Alert.alert('Account deleted', 'Your saved details are gone. Your bookings stay valid.');
  }

  const name = me ? me.profile.first_name : '';
  const list = data ? (focus ? [...data.bookings].sort((a, b) => (b.number === focus) - (a.number === focus)) : data.bookings) : [];
  return (
    <View style={{ flex: 1 }}>
      <View style={[s.top, { borderColor: c.line }]}>
        <Text style={[s.h2, { color: c.ink, flex: 1, marginBottom: 0 }]} numberOfLines={1}>{name ? 'Hi, ' + name : 'My account'}</Text>
        <Pressable onPress={leave}><Text style={[s.link, { color: c.muted, marginTop: 0 }]}>Sign out</Text></Pressable>
      </View>
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', paddingHorizontal: 16, paddingVertical: 8, gap: 8 }}>
        {TABS.map(([k, label]) => (
          <Pressable key={k} accessibilityRole="tab" accessibilityState={{ selected: tab === k }} onPress={() => setTab(k)} style={[s.chip, { borderColor: tab === k ? c.accent : c.line, backgroundColor: tab === k ? c.accent : c.card }]}>
            <Text style={{ color: tab === k ? '#15171C' : c.ink, fontWeight: '700' }}>{label}</Text>
          </Pressable>
        ))}
      </View>
      {!me || !data ? (busy ? <ActivityIndicator style={{ marginTop: 40 }} /> : <View style={s.pad}><Button title="Try again" kind="plain" onPress={load} /></View>) : null}
      {me && data && tab === 'bookings' ? (
        <FlatList
          contentContainerStyle={s.pad}
          data={list}
          keyExtractor={(b) => b.number}
          refreshControl={<RefreshControl refreshing={busy} onRefresh={load} />}
          ListHeaderComponent={<View style={{ marginBottom: 16 }}><Button title={opening ? 'Opening…' : 'Book a transfer'} disabled={opening} onPress={book} /><Text style={[s.small, { color: c.muted }]}>Your details are filled in for you.</Text></View>}
          ListEmptyComponent={<Text style={[s.p, { color: c.muted }]}>No bookings with {data.email} yet.</Text>}
          renderItem={({ item: b }) => (
            <Pressable onPress={() => visit(b.url)} style={[s.card, { backgroundColor: c.card, borderColor: b.number === focus ? c.accent : c.line }]}>
              <Text style={[s.h2, { color: c.ink }]}>{b.route}</Text>
              <Text style={[s.p, { color: c.muted }]}>{b.when} · {b.vehicle}</Text>
              <View style={s.row}>
                <Text style={[s.tag, { color: b.status === 'cancelled' ? c.bad : c.good }]}>{b.status === 'confirmed' ? 'Confirmed' : b.status === 'completed' ? 'Completed' : 'Cancelled'}</Text>
                <Text style={[s.p, { color: c.ink }]}>{b.number} · {b.total}</Text>
              </View>
              <Text style={[s.link, { color: c.accent }]}>Open booking ›</Text>
            </Pressable>
          )}
        />
      ) : null}
      {me && data && tab === 'details' ? <Details profile={me.profile} saved={setMe} remove={remove} /> : null}
      {me && data && tab === 'people' ? <People people={me.people} saved={setMe} /> : null}
    </View>
  );
}

function Labeled({ label, ...props }) {
  const c = useTheme();
  return <View><Text style={[s.label, { color: c.muted, marginBottom: 0 }]}>{label}</Text><Field accessibilityLabel={label} {...props} style={[{ marginTop: 6 }, props.style]} /></View>;
}

function Toggle({ label, value, onChange }) {
  const c = useTheme();
  return (
    <View style={[s.row, { marginTop: 16 }]}>
      <Text style={[s.p, { color: c.ink, flex: 1 }]}>{label}</Text>
      <Switch accessibilityLabel={label} value={value} onValueChange={onChange} trackColor={{ true: c.accent }} />
    </View>
  );
}

function Details({ profile, saved, remove }) {
  const c = useTheme();
  const [f, setF] = useState(profile);
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState(null);
  const put = (k) => (v) => { setMsg(null); setF((x) => ({ ...x, [k]: v })); };
  async function save() {
    setBusy(true); setMsg(null);
    const { email, ...body } = f;
    try { const r = await call('POST', '/traveler/me', body); saved(r); setF(r.profile); setMsg({ ok: true, text: 'Saved. We fill this in on your next booking.' }); }
    catch (e) { setMsg({ ok: false, text: e.message }); }
    setBusy(false);
  }
  return (
    <ScrollView contentContainerStyle={s.pad} keyboardShouldPersistTaps="handled" automaticallyAdjustKeyboardInsets>
      <Text style={[s.p, { color: c.muted }]}>Signed in as {f.email}</Text>
      <Labeled label="First name" value={f.first_name} onChangeText={put('first_name')} autoComplete="given-name" textContentType="givenName" />
      <Labeled label="Last name" value={f.last_name} onChangeText={put('last_name')} autoComplete="family-name" textContentType="familyName" />
      <Labeled label="Mobile number, with country code" value={f.phone} onChangeText={put('phone')} placeholder="+1 305 555 0100" keyboardType="phone-pad" autoComplete="tel" />
      <Toggle label="This number has WhatsApp" value={f.whatsapp} onChange={put('whatsapp')} />
      <Labeled label="Country you live in (2 letters)" value={f.country} onChangeText={put('country')} placeholder="US" autoCapitalize="characters" maxLength={2} />
      <Labeled label="Home airport (3 letters)" value={f.home_airport} onChangeText={put('home_airport')} placeholder="MIA" autoCapitalize="characters" maxLength={3} />
      <Labeled label="Note for every driver (optional)" value={f.driver_note} onChangeText={put('driver_note')} placeholder="e.g. we travel with a stroller" multiline maxLength={300} style={{ minHeight: 80, textAlignVertical: 'top' }} />
      {msg ? <Text style={[s.p, { color: msg.ok ? c.good : c.bad }]}>{msg.text}</Text> : null}
      <Button title={busy ? 'Saving…' : 'Save my details'} disabled={busy} onPress={save} />
      <Pressable style={{ marginTop: 28 }} onPress={() => Alert.alert('Delete your account?', 'This deletes your saved details and travelers, and signs you out everywhere. Your bookings stay valid and on record.', [{ text: 'Keep it', style: 'cancel' }, { text: 'Delete', style: 'destructive', onPress: remove }])}>
        <Text style={[s.link, { color: c.bad }]}>Delete my account</Text>
      </Pressable>
    </ScrollView>
  );
}

const NEW_PERSON = { first_name: '', last_name: '', phone: '', relation: '', is_child: false, seat: '' };
const RELATIONS = [['partner', 'Partner'], ['child', 'Son or daughter'], ['family', 'Family'], ['friend', 'Friend'], ['colleague', 'Colleague']];
const SEATS = [['', 'No seat'], ['infant', 'Infant seat'], ['child', 'Child seat'], ['booster', 'Booster']];

function Choice({ options, value, onChange }) {
  const c = useTheme();
  return (
    <View style={s.wrap}>
      {options.map(([k, label]) => (
        <Pressable key={k} accessibilityRole="button" accessibilityState={{ selected: value === k }} onPress={() => onChange(k)} style={[s.chip, { borderColor: value === k ? c.accent : c.line, backgroundColor: value === k ? c.accent : c.card }]}>
          <Text style={{ color: value === k ? '#15171C' : c.ink, fontWeight: '700' }}>{label}</Text>
        </Pressable>
      ))}
    </View>
  );
}

function People({ people, saved }) {
  const c = useTheme();
  const [open, setOpen] = useState(null);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  const put = (k) => (v) => setOpen((x) => ({ ...x, [k]: v }));
  async function send(method, path, body) {
    setBusy(true); setErr('');
    try { saved(await call(method, path, body)); setOpen(null); } catch (e) { setErr(e.message); }
    setBusy(false);
  }
  return (
    <ScrollView contentContainerStyle={s.pad}>
      <Text style={[s.p, { color: c.muted }]}>Save the people who often travel with you. On your next booking, pick who is coming instead of typing their names.</Text>
      {people.map((p) => (
        <Pressable key={p.id} onPress={() => { setErr(''); setOpen(p); }} style={[s.card, { backgroundColor: c.card, borderColor: c.line, marginTop: 8, marginBottom: 0 }]}>
          <Text style={[s.h2, { color: c.ink }]}>{p.first_name} {p.last_name}</Text>
          <Text style={[s.small, { color: c.muted }]}>{[(RELATIONS.find((r) => r[0] === p.relation) || [])[1], p.is_child ? 'Child' : '', p.seat ? SEATS.find((x) => x[0] === p.seat)[1] : '', p.phone].filter(Boolean).join(' · ') || 'Tap to edit'}</Text>
        </Pressable>
      ))}
      <Button title="Add a traveler" kind={people.length ? 'plain' : 'accent'} onPress={() => { setErr(''); setOpen(NEW_PERSON); }} />
      <Modal visible={!!open} animationType="slide" onRequestClose={() => setOpen(null)} presentationStyle="pageSheet">
        {open ? (
          <SafeAreaView style={{ flex: 1, backgroundColor: c.bg }}>
            <ScrollView contentContainerStyle={s.pad} keyboardShouldPersistTaps="handled" automaticallyAdjustKeyboardInsets>
              <Pressable onPress={() => setOpen(null)}><Text style={[s.link, { color: c.muted }]}>Close</Text></Pressable>
              <Text style={[s.h1, { color: c.ink }]}>{open.id ? 'Edit traveler' : 'Add a traveler'}</Text>
              <Labeled label="First name" value={open.first_name} onChangeText={put('first_name')} autoComplete="off" />
              <Labeled label="Last name" value={open.last_name} onChangeText={put('last_name')} autoComplete="off" />
              <Labeled label="Mobile number (optional)" value={open.phone} onChangeText={put('phone')} placeholder="+1 305 555 0100" keyboardType="phone-pad" autoComplete="off" />
              <Text style={[s.label, { color: c.muted }]}>They are my</Text>
              <Choice options={RELATIONS} value={open.relation} onChange={(k) => put('relation')(k === open.relation ? '' : k)} />
              <Toggle label="This is a child" value={open.is_child} onChange={(v) => setOpen((x) => ({ ...x, is_child: v, seat: v ? x.seat : '' }))} />
              {open.is_child ? <View><Text style={[s.label, { color: c.muted }]}>Car seat they use</Text><Choice options={SEATS} value={open.seat} onChange={put('seat')} /></View> : null}
              {err ? <Text style={[s.p, { color: c.bad }]}>{err}</Text> : null}
              <Button title={busy ? 'Saving…' : 'Save'} disabled={busy || !open.first_name.trim() || !open.last_name.trim()} onPress={() => { const { id, ...body } = open; send('POST', '/traveler/people' + (id ? '/' + id : ''), body); }} />
              {open.id ? <Button title="Remove from my list" kind="plain" disabled={busy} onPress={() => send('DELETE', '/traveler/people/' + open.id)} /> : null}
            </ScrollView>
          </SafeAreaView>
        ) : null}
      </Modal>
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
          await setKey(r.key); await setRole('company');
          registerForPush();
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

async function signOutKey() {
  await unregisterPush();
  try { await call('POST', '/auth/logout'); } catch (e) {}
  await setKey(null); await setRole(null);
}

function Company({ signOut, target, clearTarget }) {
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
      if (e.status === 401 || e.status === 403) { await unregisterPush(); await setKey(null); await setRole(null); signOut(); return; }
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

  // A tapped notification about a booking: open its ride.
  useEffect(() => {
    if (!target || target.kind !== 'company' || !target.number) return;
    clearTarget();
    call('GET', '/bookings/' + encodeURIComponent(target.number))
      .then((d) => { const rides = d.rides || []; const r = rides.find((x) => x.leg === Number(target.leg)) || rides[0]; if (r) setOpen(r); })
      .catch(() => {});
  }, [target, clearTarget]);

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
        <Pressable onPress={async () => { await signOutKey(); signOut(); }}><Text style={[s.link, { color: c.muted }]}>Sign out</Text></Pressable>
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

/* ---------- Driver sign-in (the link from the invitation email) ---------- */

function DriverLink({ back, done, initialCode }) {
  const c = useTheme();
  const [link, setLink] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');

  const signIn = useCallback(async (code) => {
    setBusy(true); setErr('');
    try {
      const r = await call('POST', '/auth/driver-link', { code, device: Platform.OS }, { anonymous: true });
      await setKey(r.key); await setRole('driver');
      registerForPush();
      done();
    } catch (e) { setErr(e.message); }
    setBusy(false);
  }, [done]);

  useEffect(() => { if (initialCode) signIn(initialCode); }, [initialCode, signIn]);

  return (
    <ScrollView contentContainerStyle={s.pad} keyboardShouldPersistTaps="handled">
      <Pressable onPress={back}><Text style={[s.link, { color: c.muted }]}>‹ Back</Text></Pressable>
      <Text style={[s.h1, { color: c.ink }]}>Driver sign-in</Text>
      <Text style={[s.p, { color: c.muted }]}>Your company sends you an email with a sign-in link. Open it on this phone, or paste the link or the code here. Each link works once.</Text>
      <Field value={link} onChangeText={setLink} placeholder="https://airporttransportation.com/driver-app/?c=…" autoCapitalize="none" autoCorrect={false} />
      <Button title={busy ? 'Signing in…' : 'Sign in'} disabled={busy || !driverCodeFromLink(link)} onPress={() => signIn(driverCodeFromLink(link))} />
      {busy ? <ActivityIndicator style={{ marginTop: 16 }} /> : null}
      {err ? <Text style={[s.p, { color: c.bad }]}>{err}</Text> : null}
    </ScrollView>
  );
}

/* ---------- Driver home: my rides ---------- */

const DRIVER_FILTERS = [['today', 'Today'], ['upcoming', 'Upcoming'], ['past', 'Past']];

function Driver({ signOut, target, clearTarget }) {
  const c = useTheme();
  const [me, setMe] = useState(null);
  const [filter, setFilter] = useState('today');
  const [list, setList] = useState(null);
  const [busy, setBusy] = useState(false);
  const [open, setOpen] = useState(null);

  const load = useCallback(async (f) => {
    setBusy(true);
    try {
      const r = await call('GET', '/driver/rides?filter=' + f);
      setList(r.rows);
    } catch (e) {
      if (e.status === 401 || e.status === 403) { await unregisterPush(); await setKey(null); await setRole(null); signOut(); return; }
      Alert.alert('Could not load rides', e.message);
    }
    setBusy(false);
  }, [signOut]);

  const openRide = useCallback(async (leg) => {
    try { setOpen(await call('GET', '/driver/rides/' + leg)); } catch (e) { Alert.alert('Ride', e.message); }
  }, []);

  useEffect(() => { call('GET', '/me').then(setMe).catch(() => {}); }, []);
  useEffect(() => { load(filter); }, [filter, load]);
  useEffect(() => {
    if (!target || target.kind !== 'driver_ride' || !target.leg) return;
    clearTarget();
    openRide(target.leg);
  }, [target, clearTarget, openRide]);

  async function act(action, body, ok) {
    try {
      const r = await call('POST', '/driver/rides/' + open.leg + '/' + action, body || {});
      setOpen(r); load(filter);
      if (ok) Alert.alert(ok);
    } catch (e) { Alert.alert('Not done', e.message); }
  }

  return (
    <View style={{ flex: 1 }}>
      <View style={[s.top, { borderColor: c.line }]}>
        <View style={{ flex: 1 }}>
          <Text style={[s.h2, { color: c.ink }]} numberOfLines={1}>{me && me.driver ? me.driver.name : 'My rides'}</Text>
          {me && me.company ? <Text style={[s.small, { color: c.muted, marginTop: 0 }]} numberOfLines={1}>{me.company.name}</Text> : null}
        </View>
        <Pressable onPress={async () => { await signOutKey(); signOut(); }}><Text style={[s.link, { color: c.muted }]}>Sign out</Text></Pressable>
      </View>
      <View style={{ flexDirection: 'row', paddingHorizontal: 16, paddingVertical: 8, gap: 8 }}>
        {DRIVER_FILTERS.map(([k, label]) => (
          <Pressable key={k} onPress={() => setFilter(k)} style={[s.chip, { borderColor: filter === k ? c.accent : c.line, backgroundColor: filter === k ? c.accent : c.card }]}>
            <Text style={{ color: filter === k ? '#15171C' : c.ink, fontWeight: '700' }}>{label}</Text>
          </Pressable>
        ))}
      </View>
      <FlatList
        data={list || []}
        keyExtractor={(r) => String(r.leg)}
        contentContainerStyle={{ padding: 16, paddingTop: 4 }}
        refreshControl={<RefreshControl refreshing={busy} onRefresh={() => load(filter)} />}
        ListEmptyComponent={list ? <Text style={[s.p, { color: c.muted }]}>No rides here.</Text> : <ActivityIndicator />}
        renderItem={({ item: r }) => (
          <Pressable onPress={() => openRide(r.leg)} style={[s.card, { backgroundColor: c.card, borderColor: r.state ? c.accent : c.line }]}>
            <View style={s.row}>
              <Text style={[s.time, { color: c.ink }]}>{r.day} · {r.time}</Text>
              <Text style={[s.tag, { color: r.open ? c.warn : c.good }]}>{r.status}</Text>
            </View>
            <Text style={[s.p, { color: c.ink }]}>{r.from} → {r.to}</Text>
            <Text style={[s.small, { color: c.muted }]}>{r.direction}{r.flight ? ' · ' + r.flight : ''} · {r.traveler} · {r.pax} pax · {r.bags} bags</Text>
          </Pressable>
        )}
      />
      <Modal visible={!!open} animationType="slide" onRequestClose={() => setOpen(null)} presentationStyle="pageSheet">
        {open ? <DriverRide ride={open} close={() => setOpen(null)} act={act} /> : null}
      </Modal>
    </View>
  );
}

function Fact({ label, value }) {
  const c = useTheme();
  if (!value) return null;
  return (
    <View style={{ marginTop: 10 }}>
      <Text style={[s.label, { color: c.muted, marginTop: 0, marginBottom: 2 }]}>{label}</Text>
      <Text style={[s.p, { color: c.ink, marginVertical: 0 }]}>{value}</Text>
    </View>
  );
}

function DriverRide({ ride: r, close, act }) {
  const c = useTheme();
  const [note, setNote] = useState('');
  const digits = String(r.phone || '').replace(/[^0-9]/g, '');
  const pax = r.adults + (r.adults === 1 ? ' adult' : ' adults') + (r.children ? ', ' + r.children + (r.children === 1 ? ' child' : ' children') : '');
  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: c.bg }}>
      <ScrollView contentContainerStyle={s.pad} keyboardShouldPersistTaps="handled">
        <Pressable onPress={close}><Text style={[s.link, { color: c.muted }]}>Close</Text></Pressable>
        <Text style={[s.h1, { color: c.ink }]}>{r.day} · {r.time}</Text>
        <Text style={[s.tag, { color: r.open ? c.warn : c.good }]}>{r.status} · {r.number}</Text>
        <Fact label={r.direction === 'Arrival' ? 'Flight (lands)' : 'Flight (departs)'} value={[r.flight, r.flight_time].filter(Boolean).join(' · ')} />
        <Fact label="Pickup" value={r.from} />
        <Fact label="Drop-off" value={r.to} />
        <Fact label="Passengers" value={pax} />
        <Fact label="Luggage" value={r.bags + ' suitcases, ' + r.carry_ons + ' carry-ons'} />
        <Fact label="Vehicle" value={[r.vehicle, r.unit].filter(Boolean).join(' · ')} />
        <Fact label="Traveler" value={r.traveler + (r.phone ? ' · ' + r.phone : '')} />
        {digits ? (
          <View style={s.wrap}>
            <Button kind="plain" title="Call" onPress={() => Linking.openURL('tel:+' + digits)} />
            {r.whatsapp ? <Button kind="plain" title="WhatsApp" onPress={() => Linking.openURL('https://wa.me/' + digits)} /> : null}
          </View>
        ) : null}
        <Fact label="Hotel booking under" value={r.hotel} />
        <Fact label="Note from the traveler" value={r.notes} />
        <Fact label="Extras to bring" value={(r.extras || []).join(', ')} />
        {(r.meeting || []).length ? <Text style={[s.label, { color: c.muted }]}>Meeting point</Text> : null}
        {(r.meeting || []).map((set, i) => (
          <View key={i} style={[s.card, { backgroundColor: c.card, borderColor: c.line, marginTop: 6 }]}>
            {set.terminal ? <Text style={[s.h2, { color: c.warn }]}>{set.terminal}</Text> : null}
            {set.steps.map((st, j) => (
              <Text key={j} style={[s.small, { color: c.ink }]}>{j + 1}. <Text style={{ fontWeight: '800' }}>{st.title}</Text>{st.text ? ' · ' + st.text : ''}</Text>
            ))}
          </View>
        ))}
        {r.open && r.can_move ? (
          <View style={s.wrap}>
            {r.state !== 'on_way' && r.state !== 'arrived' ? <Button title="On my way" onPress={() => act('on-my-way', {}, 'The traveler is told you are on the way.')} /> : null}
            {r.state !== 'arrived' ? <Button title="I'm here" kind="plain" onPress={() => act('arrived', {}, 'The traveler is told you are here.')} /> : null}
          </View>
        ) : null}
        {r.open && !r.can_move ? <Text style={[s.small, { color: c.muted }]}>“On my way” and the service code open 12 hours before pickup.</Text> : null}
        {r.can_code ? <CodeBox onDone={(code) => act('complete', { code }, 'Ride completed.')} /> : null}
        {r.can_code ? <Text style={[s.small, { color: c.muted }]}>{r.tries} tries left.</Text> : null}
        {r.can_noshow ? (
          <View style={{ marginTop: 16 }}>
            <Text style={[s.label, { color: c.muted }]}>Traveler didn't show up</Text>
            <Field value={note} onChangeText={setNote} placeholder="How long you waited, where, and whether you reached the traveler" multiline style={{ minHeight: 80, textAlignVertical: 'top' }} />
            <Button title="Report no-show" kind="danger" disabled={note.trim().length < 10} onPress={() => Alert.alert('No-show', 'Report that the traveler did not show up?', [{ text: 'Cancel' }, { text: 'Report', style: 'destructive', onPress: () => act('no-show', { note: note.trim() }, 'Reported. Our team checks it with the traveler.') }])} />
          </View>
        ) : null}
      </ScrollView>
    </SafeAreaView>
  );
}

/* ---------- App ---------- */

export default function App() {
  const c = useTheme();
  const [screen, setScreen] = useState('loading');
  const [linkToken, setLinkToken] = useState(null);
  const [driverCode, setDriverCode] = useState(null);
  const [target, setTarget] = useState(null); // what a tapped notification is about
  const clearTarget = useCallback(() => setTarget(null), []);

  const toStart = useCallback(() => setScreen('start'), []);
  const travelerIn = useCallback(() => { setLinkToken(null); setScreen('traveler'); }, []);

  // Signed in with a key: GET /me says whether it is a traveler, a company or a driver.
  const routeKey = useCallback(async () => {
    try {
      const me = await call('GET', '/me');
      const role = ['driver', 'traveler'].includes(me.role) ? me.role : 'company';
      await setRole(role);
      setScreen(role);
    } catch (e) {
      if (e.status === 401 || e.status === 403) { await setKey(null); await setRole(null); setScreen('start'); return; }
      setScreen((await getRole()) || 'company'); // offline: last known role
    }
  }, []);

  useEffect(() => {
    // A My bookings link signs the traveler in, unless a company or driver is using this phone.
    async function openLink(t) {
      const role = (await getKey()) ? await getRole() : null;
      if (role === 'company' || role === 'driver') { Linking.openURL('https://airporttransportation.com/manage-booking/'); routeKey(); return; }
      if (role === 'traveler') { routeKey(); return; } // already signed in
      setLinkToken(t); setScreen('travelerlogin');
    }
    function fromUrl(url) {
      const code = /driver/.test(String(url || '')) ? driverCodeFromLink(url) : '';
      if (code) { setDriverCode(code); setScreen('driverlink'); return true; }
      const t = tokenFromLink(url);
      if (t) { openLink(t); return true; }
      return false;
    }
    (async () => {
      if (fromUrl(await ExpoLinking.getInitialURL())) return;
      if (await getKey()) { routeKey(); return; }
      const old = await getTravelerToken(); // signed in with version 1.0
      if (old) { setLinkToken(old); setScreen('travelerlogin'); return; }
      setScreen('start');
    })();
    const sub = ExpoLinking.addEventListener('url', ({ url }) => fromUrl(url));
    const stop = listenForTaps((d) => {
      setTarget(d);
    });
    return () => { sub.remove(); stop(); };
  }, [routeKey]);

  return (
    <SafeAreaProvider>
      <SafeAreaView style={{ flex: 1, backgroundColor: c.bg }}>
        <StatusBar style="auto" />
        {screen === 'loading' ? <ActivityIndicator style={{ marginTop: 80 }} /> : null}
        {screen === 'start' ? <Start go={setScreen} /> : null}
        {screen === 'travelerlogin' ? <TravelerSignIn back={() => { setLinkToken(null); setTravelerToken(null); setScreen('start'); }} done={travelerIn} linkToken={linkToken} /> : null}
        {screen === 'traveler' ? <Traveler signOut={toStart} focus={target && target.kind === 'booking' ? target.number : null} /> : null}
        {screen === 'login' ? <Login back={() => setScreen('start')} done={() => setScreen('company')} /> : null}
        {screen === 'driverlink' ? <DriverLink back={() => { setDriverCode(null); setScreen('start'); }} done={() => { setDriverCode(null); setScreen('driver'); }} initialCode={driverCode} /> : null}
        {screen === 'company' ? <Company signOut={() => setScreen('start')} target={target} clearTarget={clearTarget} /> : null}
        {screen === 'driver' ? <Driver signOut={() => setScreen('start')} target={target} clearTarget={clearTarget} /> : null}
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
