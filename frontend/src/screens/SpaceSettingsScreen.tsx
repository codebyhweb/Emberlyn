import React, { useEffect, useState } from 'react';
import {
  KeyboardAvoidingView,
  Platform,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  TouchableOpacity,
  View,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import EmberlynLogoMark from '../components/EmberlynLogoMark';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import { RootStackParamList } from '../navigation/types';
import { updateSpaceSettings } from '../store/slices/authSlice';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { showToast } from '../store/slices/uiSlice';

type Props = NativeStackScreenProps<RootStackParamList, 'SpaceSettings'>;

const bodyFont = 'PlusJakartaSans_400Regular';

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

const ordinal = (n: number) => {
  if (n % 100 >= 11 && n % 100 <= 13) return `${n}th`;
  switch (n % 10) {
    case 1: return `${n}st`;
    case 2: return `${n}nd`;
    case 3: return `${n}rd`;
    default: return `${n}th`;
  }
};

/** "2026-05-24" -> "24th May, 2026" */
const formatDisplayDate = (iso: string) => {
  const d = new Date(`${iso}T00:00:00`);
  if (Number.isNaN(d.getTime())) return iso;
  return `${ordinal(d.getDate())} ${MONTHS[d.getMonth()]}, ${d.getFullYear()}`;
};

/** Space settings — the creator can set the name + anniversary date. */
export default function SpaceSettingsScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { user, spaces, activeSpaceId, status } = useAppSelector((state) => state.auth);
  const loading = status === 'loading';

  const space = spaces.find((s) => s.id === activeSpaceId) ?? spaces[0] ?? null;
  const isCreator = space != null && user != null && space.created_by === user.id;

  const todayDate = new Date();
  const [name, setName] = useState(space?.name ?? '');
  const [focused, setFocused] = useState(false);
  const [year, setYear] = useState<number>(() => {
    const y = parseInt(space?.anniversary_date?.slice(0, 4) ?? '', 10);
    return Number.isNaN(y) ? todayDate.getFullYear() : y;
  });
  const [month, setMonth] = useState<number>(() => {
    const m = parseInt(space?.anniversary_date?.slice(5, 7) ?? '', 10) - 1;
    return Number.isNaN(m) || m < 0 ? todayDate.getMonth() : m;
  });
  const [day, setDay] = useState<string>(() => {
    const d = parseInt(space?.anniversary_date?.slice(8, 10) ?? '', 10);
    return Number.isNaN(d) ? String(todayDate.getDate()) : String(d);
  });
  const [dayFocused, setDayFocused] = useState(false);

  useEffect(() => {
    if (space) {
      setName(space.name);
      const ad = space.anniversary_date ?? '';
      if (ad) {
        setYear(parseInt(ad.slice(0, 4), 10));
        setMonth(parseInt(ad.slice(5, 7), 10) - 1);
        setDay(String(parseInt(ad.slice(8, 10), 10)));
      } else {
        const t = new Date();
        setYear(t.getFullYear());
        setMonth(t.getMonth());
        setDay(String(t.getDate()));
      }
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [space?.id]);

  const pad2 = (n: number) => String(n).padStart(2, '0');

  const buildAnniversary = (): string => {
    const d = parseInt(day, 10);
    const maxDay = new Date(year, month + 1, 0).getDate();
    if (Number.isNaN(d) || d < 1 || d > maxDay) return '';
    return `${year}-${pad2(month + 1)}-${pad2(d)}`;
  };

  const previewIso = buildAnniversary();

  const canSave = name.trim().length >= 2;

  const setQuickDate = (d: Date) => {
    setYear(d.getFullYear());
    setMonth(d.getMonth());
    setDay(String(d.getDate()));
  };

  const onSave = async () => {
    if (!space || !canSave || loading) {
      return;
    }
    if (!previewIso) {
      dispatch(showToast({ type: 'error', message: 'Enter a valid day for the anniversary.' }));
      return;
    }
    try {
      await dispatch(
        updateSpaceSettings({
          space_id: space.id,
          name: name.trim(),
          anniversary_date: previewIso,
        }),
      ).unwrap();
      dispatch(showToast({ type: 'success', message: 'Space updated' }));
    } catch (err) {
      dispatch(showToast({ type: 'error', message: String(err) }));
    }
  };

  return (
    <KeyboardAvoidingView style={styles.flex} behavior={Platform.OS === 'ios' ? 'padding' : 'height'}>
      <LinearGradient colors={['#0B1712', '#08110D', '#070F0B']} locations={[0, 0.6, 1]} style={styles.flex}>
        <ScrollView
          style={styles.flex}
          contentContainerStyle={styles.content}
          keyboardShouldPersistTaps="handled"
          showsVerticalScrollIndicator={false}
        >
          <View style={styles.header}>
            <TouchableOpacity style={styles.backButton} onPress={() => navigation.goBack()} activeOpacity={0.8}>
              <Text style={styles.backButtonText}>‹</Text>
            </TouchableOpacity>
          </View>

          <View style={styles.markWrap}>
            <EmberlynLogoMark size={56} />
          </View>

          <Text style={styles.title}>Space settings</Text>
          <Text style={styles.subtitle}>
            {isCreator
              ? 'Set the details for your space — the dashboard uses these.'
              : 'These details are set by the creator of this space.'}
          </Text>

          {space && (
            <>
              <Text style={styles.label}>Space name</Text>
              <TextInput
                style={[styles.input, focused && styles.inputFocused]}
                value={name}
                onChangeText={setName}
                onFocus={() => setFocused(true)}
                onBlur={() => setFocused(false)}
                placeholder="e.g. Us two"
                placeholderTextColor="rgba(200,224,214,0.3)"
                editable={isCreator}
                selectionColor="#34D399"
                keyboardAppearance="dark"
              />

              <Text style={styles.label}>Anniversary date</Text>

              {isCreator ? (
                <>
                  <Text style={styles.pickerSubLabel}>Year</Text>
                  <View style={styles.stepperRow}>
                    <TouchableOpacity onPress={() => setYear((y) => y - 1)} style={styles.stepperBtn} hitSlop={6}>
                      <Text style={styles.stepperText}>‹</Text>
                    </TouchableOpacity>
                    <Text style={styles.stepperValue}>{year}</Text>
                    <TouchableOpacity onPress={() => setYear((y) => y + 1)} style={styles.stepperBtn} hitSlop={6}>
                      <Text style={styles.stepperText}>›</Text>
                    </TouchableOpacity>
                  </View>

                  <Text style={styles.pickerSubLabel}>Month</Text>
                  <View style={styles.monthGrid}>
                    {MONTHS.map((m, i) => (
                      <TouchableOpacity
                        key={m}
                        onPress={() => setMonth(i)}
                        style={[styles.monthChip, month === i && styles.monthChipSelected]}
                      >
                        <Text style={[styles.monthChipText, month === i && styles.monthChipTextSelected]}>{m}</Text>
                      </TouchableOpacity>
                    ))}
                  </View>

                  <Text style={styles.pickerSubLabel}>Day</Text>
                  <TextInput
                    style={[styles.dayInput, dayFocused && styles.inputFocused]}
                    value={day}
                    onChangeText={(t) => setDay(t.replace(/\D/g, '').slice(0, 2))}
                    onFocus={() => setDayFocused(true)}
                    onBlur={() => setDayFocused(false)}
                    placeholder="1"
                    placeholderTextColor="rgba(200,224,214,0.3)"
                    keyboardType="number-pad"
                    selectionColor="#34D399"
                  />

                  {previewIso ? (
                    <Text style={styles.preview}>Anniversary: {formatDisplayDate(previewIso)}</Text>
                  ) : null}

                  <View style={styles.quickRow}>
                    <TouchableOpacity style={styles.quickBtn} activeOpacity={0.8} onPress={() => setQuickDate(new Date())}>
                      <Text style={styles.quickText}>Today</Text>
                    </TouchableOpacity>
                    <TouchableOpacity style={styles.quickBtn} activeOpacity={0.8} onPress={() => setQuickDate(new Date(Date.now() - 365 * 86400000))}>
                      <Text style={styles.quickText}>1 year ago</Text>
                    </TouchableOpacity>
                    <TouchableOpacity style={styles.quickBtn} activeOpacity={0.8} onPress={() => setDay('')}>
                      <Text style={styles.quickText}>Clear</Text>
                    </TouchableOpacity>
                  </View>
                </>
              ) : (
                <Text style={styles.metaValue}>
                  {space.anniversary_date ? formatDisplayDate(space.anniversary_date) : 'Not set'}
                </Text>
              )}

              <Text style={styles.hint}>The dashboard counts your days together from this date.</Text>

              <View style={styles.metaRow}>
                <Text style={styles.metaLabel}>Space code</Text>
                <Text style={styles.metaValue}>{space.code}</Text>
              </View>
              <View style={styles.metaRow}>
                <Text style={styles.metaLabel}>Created</Text>
                <Text style={styles.metaValue}>{formatDisplayDate(space.created_at?.slice(0, 10))}</Text>
              </View>

              {isCreator ? (
                <View style={styles.footer}>
                  <Pressable
                    onPress={onSave}
                    disabled={!canSave || loading}
                    style={({ pressed }) => [styles.ctaWrap, (!canSave || loading) && styles.ctaDisabled, pressed && styles.ctaPressed]}
                  >
                    <LinearGradient colors={['#10B981', '#059669']} style={styles.cta}>
                      <Text style={styles.ctaText}>{loading ? 'Saving…' : 'Save changes'}</Text>
                    </LinearGradient>
                  </Pressable>
                </View>
              ) : (
                <View style={styles.readonlyNote}>
                  <Text style={styles.readonlyText}>Only the creator can edit these details.</Text>
                </View>
              )}
            </>
          )}
        </ScrollView>
      </LinearGradient>
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1, backgroundColor: '#07100C' },
  content: { flexGrow: 1, paddingHorizontal: 34, paddingTop: 60, paddingBottom: 40 },
  header: { marginBottom: 26 },
  backButton: {
    width: 44, height: 44, borderRadius: 22,
    backgroundColor: 'rgba(255,255,255,0.04)',
    borderWidth: 1, borderColor: 'rgba(16,185,129,0.15)',
    justifyContent: 'center', alignItems: 'center',
  },
  backButtonText: { color: '#DCEFE7', fontSize: 28, lineHeight: 32, marginLeft: -2, marginTop: -4 },
  markWrap: { marginBottom: 22 },
  title: { fontFamily: 'InstrumentSerif_400Regular', fontSize: 34, lineHeight: 38, color: '#F2FBF7', letterSpacing: -0.5, marginBottom: 14 },
  subtitle: { color: 'rgba(200,224,214,0.55)', fontSize: 14.5, lineHeight: 23, marginBottom: 28 },
  label: { fontSize: 12, letterSpacing: 1.5, textTransform: 'uppercase', color: 'rgba(163,214,193,0.7)', marginBottom: 8 },
  input: {
    backgroundColor: 'rgba(255,255,255,0.06)',
    borderWidth: 1, borderColor: 'rgba(255,255,255,0.1)',
    borderRadius: 16,
    paddingVertical: 15, paddingHorizontal: 16,
    color: '#EEF7F2', fontSize: 15,
    marginBottom: 16,
  },
  inputFocused: { borderColor: 'rgba(52,211,153,0.5)', backgroundColor: 'rgba(52,211,153,0.05)' },
  pickerSubLabel: { fontSize: 12, letterSpacing: 1.5, textTransform: 'uppercase', color: 'rgba(163,214,193,0.7)', marginBottom: 8 },
  stepperRow: { flexDirection: 'row', alignItems: 'center', gap: 18, marginBottom: 18 },
  stepperBtn: { width: 40, height: 40, borderRadius: 20, backgroundColor: 'rgba(255,255,255,0.05)', borderWidth: 1, borderColor: 'rgba(52,211,153,0.25)', alignItems: 'center', justifyContent: 'center' },
  stepperText: { color: '#34D399', fontSize: 22, lineHeight: 26, marginTop: -2 },
  stepperValue: { color: '#EEF7F2', fontSize: 20, fontWeight: '700', fontFamily: bodyFont, minWidth: 80, textAlign: 'center' },
  monthGrid: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 18 },
  monthChip: { paddingHorizontal: 12, paddingVertical: 8, borderRadius: 999, backgroundColor: 'rgba(255,255,255,0.05)', borderWidth: 1, borderColor: 'rgba(255,255,255,0.08)' },
  monthChipSelected: { backgroundColor: 'rgba(16,185,129,0.16)', borderColor: 'rgba(52,211,153,0.5)' },
  monthChipText: { color: 'rgba(200,224,214,0.6)', fontSize: 13, fontWeight: '600', fontFamily: bodyFont },
  monthChipTextSelected: { color: '#34D399' },
  dayInput: {
    backgroundColor: 'rgba(255,255,255,0.06)',
    borderWidth: 1, borderColor: 'rgba(255,255,255,0.1)',
    borderRadius: 16,
    paddingVertical: 15, paddingHorizontal: 16,
    color: '#EEF7F2', fontSize: 15,
    width: 90, marginBottom: 14,
  },
  preview: { color: '#34D399', fontSize: 13.5, fontWeight: '600', fontFamily: bodyFont, marginBottom: 14 },
  hint: { color: 'rgba(200,224,214,0.4)', fontSize: 12.5, marginTop: -8, marginBottom: 14, lineHeight: 18 },
  quickRow: { flexDirection: 'row', gap: 10, marginBottom: 24 },
  quickBtn: {
    paddingHorizontal: 14, paddingVertical: 9,
    borderRadius: 999,
    backgroundColor: 'rgba(255,255,255,0.05)',
    borderWidth: 1, borderColor: 'rgba(52,211,153,0.25)',
  },
  quickText: { color: '#34D399', fontSize: 13, fontWeight: '600', fontFamily: bodyFont },
  metaRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingVertical: 12, borderBottomWidth: 1, borderBottomColor: 'rgba(255,255,255,0.06)' },
  metaLabel: { color: 'rgba(200,224,214,0.5)', fontSize: 13, fontFamily: bodyFont },
  metaValue: { color: '#EEF7F2', fontSize: 13, fontWeight: '600', fontFamily: bodyFont },
  footer: { marginTop: 'auto', paddingTop: 40 },
  ctaWrap: {
    width: '100%', borderRadius: 18, overflow: 'hidden',
    shadowColor: '#10B981', shadowOffset: { width: 0, height: 10 }, shadowOpacity: 0.6, shadowRadius: 15, elevation: 8,
  },
  cta: { width: '100%', paddingVertical: 17, borderRadius: 18, alignItems: 'center', justifyContent: 'center' },
  ctaText: { color: '#04120C', fontWeight: '700', fontSize: 16, fontFamily: bodyFont },
  ctaPressed: { opacity: 0.9 },
  ctaDisabled: { opacity: 0.5 },
  readonlyNote: { marginTop: 32, padding: 16, borderRadius: 16, backgroundColor: 'rgba(255,255,255,0.04)', borderWidth: 1, borderColor: 'rgba(255,255,255,0.08)', alignItems: 'center' },
  readonlyText: { color: 'rgba(200,224,214,0.6)', fontSize: 13, fontFamily: bodyFont },
});
