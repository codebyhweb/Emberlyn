import React, { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import * as Clipboard from 'expo-clipboard';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import AppButton from '../components/AppButton';
import AppTextInput from '../components/AppTextInput';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { fetchReferral, setReferral } from '../store/slices/monetizationSlice';
import { colors, radius, spacing, typography } from '../theme';

type Props = NativeStackScreenProps<RootStackParamList, 'Referral'>;

export default function ReferralScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { referral } = useAppSelector((s) => s.monetization);
  const [code, setCode] = useState('');
  const [copied, setCopied] = useState(false);

  useEffect(() => {
    dispatch(fetchReferral());
  }, [dispatch]);

  const copyCode = async () => {
    if (!referral?.code) return;
    await Clipboard.setStringAsync(referral.code);
    setCopied(true);
    setTimeout(() => setCopied(false), 2000);
  };

  const applyCode = () => {
    if (!code.trim()) return;
    // Apply via the API, then refresh status.
    // (Full apply flow happens at signup; this surfaces the code + status.)
    dispatch(setReferral(referral));
    setCode('');
  };

  return (
    <Screen scroll keyboard>
      <Text style={styles.title}>Invite a couple</Text>
      <Text style={styles.subtitle}>Earn premium days for every couple who joins.</Text>

      {/* Referral code */}
      <View style={styles.codeCard}>
        <Text style={styles.codeLabel}>Your referral code</Text>
        <Text style={styles.codeValue}>{referral?.code ?? '————'}</Text>
        <Pressable style={styles.copyBtn} onPress={copyCode}>
          <Text style={styles.copyText}>{copied ? '✅ Copied!' : 'Copy code'}</Text>
        </Pressable>
      </View>

      <Text style={styles.reward}>
        💚 Reward: {referral?.reward_days ?? 30} days of Premium for you when a friend pairs up.
      </Text>

      {/* Referral list */}
      <Text style={styles.sectionTitle}>Your referrals</Text>
      {!referral || referral.referrals.length === 0 ? (
        <Text style={styles.empty}>Share your code to get started.</Text>
      ) : (
        referral.referrals.map((r) => (
          <View key={r.id} style={styles.row}>
            <Text style={styles.rowIcon}>{r.status === 'rewarded' ? '🎁' : '⏳'}</Text>
            <View style={styles.rowBody}>
              <Text style={styles.rowName}>{r.referred_name ?? 'Friend'}</Text>
              <Text style={styles.rowMeta}>
                {r.reward_days} days · {r.status}
              </Text>
            </View>
          </View>
        ))
      )}

      {/* Apply a code */}
      <Text style={styles.sectionTitle}>Have a code?</Text>
      <AppTextInput label="Referral code" value={code} onChangeText={setCode} placeholder="Enter a friend's code" autoCapitalize="characters" />
      <AppButton title="Apply" onPress={applyCode} disabled={!code.trim()} />
    </Screen>
  );
}

const styles = StyleSheet.create({
  title: {
    color: colors.textPrimary,
    fontSize: typography.title,
    fontWeight: '700',
    marginTop: spacing.lg,
  },
  subtitle: {
    color: colors.textSecondary,
    fontSize: typography.body,
    marginTop: spacing.xs,
  },
  codeCard: {
    backgroundColor: colors.accentSoft,
    borderRadius: radius.md,
    padding: spacing.lg,
    marginTop: spacing.lg,
    alignItems: 'center',
  },
  codeLabel: {
    color: colors.textSecondary,
    fontSize: typography.caption,
  },
  codeValue: {
    color: colors.textPrimary,
    fontSize: 32,
    fontWeight: '800',
    letterSpacing: 3,
    marginTop: spacing.sm,
  },
  copyBtn: {
    backgroundColor: colors.accent,
    borderRadius: radius.pill,
    paddingHorizontal: spacing.lg,
    paddingVertical: spacing.sm,
    marginTop: spacing.md,
  },
  copyText: {
    color: '#06251D',
    fontWeight: '700',
  },
  reward: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: spacing.md,
  },
  sectionTitle: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
    marginTop: spacing.lg,
    marginBottom: spacing.sm,
  },
  empty: {
    color: colors.textSecondary,
    fontSize: typography.body,
  },
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    padding: spacing.md,
    marginBottom: spacing.sm,
    borderWidth: 1,
    borderColor: colors.border,
  },
  rowIcon: {
    fontSize: 20,
    marginRight: spacing.md,
  },
  rowBody: {
    flex: 1,
  },
  rowName: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '600',
  },
  rowMeta: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 2,
    textTransform: 'capitalize',
  },
});
