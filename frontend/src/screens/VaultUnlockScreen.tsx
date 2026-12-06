import React, { useEffect, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import AppButton from '../components/AppButton';
import AppTextInput from '../components/AppTextInput';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { fetchPinStatus, setVaultPin, unlockVault } from '../store/slices/vaultSlice';
import { colors, spacing, typography } from '../theme';

type Props = NativeStackScreenProps<RootStackParamList, 'VaultUnlock'>;

/**
 * Vault unlock: set or enter the PIN. Biometrics live only on-device
 * (future); the server stores only a bcrypt PIN hash and issues a short
 * lived vault token on success.
 */
export default function VaultUnlockScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { hasPin, error } = useAppSelector((s) => s.vault);
  const [pin, setPin] = useState('');
  const [confirm, setConfirm] = useState('');
  const [busy, setBusy] = useState(false);
  const [mode, setMode] = useState<'enter' | 'set'>('enter');

  useEffect(() => {
    dispatch(fetchPinStatus());
  }, [dispatch]);

  useEffect(() => {
    setMode(hasPin === true ? 'enter' : 'set');
  }, [hasPin]);

  const handleSubmit = async () => {
    if (busy) return;
    if (mode === 'set') {
      if (pin.length < 4 || !/^[0-9]+$/.test(pin)) {
        return;
      }
      if (pin !== confirm) {
        return;
      }
      setBusy(true);
      const result = await dispatch(setVaultPin(pin));
      setBusy(false);
      if (setVaultPin.fulfilled.match(result)) {
        // Now unlocked via the freshly-set PIN.
        const unlockResult = await dispatch(unlockVault(pin));
        if (unlockVault.fulfilled.match(unlockResult)) {
          navigation.goBack();
        }
      }
      return;
    }
    setBusy(true);
    const result = await dispatch(unlockVault(pin));
    setBusy(false);
    if (unlockVault.fulfilled.match(result)) {
      navigation.goBack();
    }
  };

  return (
    <Screen keyboard>
      <View style={styles.content}>
        <Text style={styles.icon}>🔐</Text>
        <Text style={styles.title}>{mode === 'set' ? 'Set your Vault PIN' : 'Unlock the Vault'}</Text>
        <Text style={styles.subtitle}>
          {mode === 'set'
            ? 'Choose a 4+ digit PIN. It is stored as a one-way hash — never in plaintext.'
            : 'Enter your PIN to view locked items.'}
        </Text>

        <AppTextInput
          label="PIN"
          value={pin}
          onChangeText={setPin}
          placeholder="••••"
          keyboardType="number-pad"
          secureTextEntry
          maxLength={16}
        />
        {mode === 'set' ? (
          <AppTextInput
            label="Confirm PIN"
            value={confirm}
            onChangeText={setConfirm}
            placeholder="••••"
            keyboardType="number-pad"
            secureTextEntry
            maxLength={16}
          />
        ) : null}

        {error ? <Text style={styles.error}>{error}</Text> : null}

        <AppButton
          title={busy ? 'Please wait…' : mode === 'set' ? 'Set PIN & unlock' : 'Unlock'}
          onPress={handleSubmit}
          disabled={busy || pin.length < 4}
        />
      </View>
    </Screen>
  );
}

const styles = StyleSheet.create({
  content: {
    flex: 1,
    justifyContent: 'center',
    padding: 24,
  },
  icon: {
    fontSize: 48,
    textAlign: 'center',
  },
  title: {
    color: colors.textPrimary,
    fontSize: typography.title,
    fontWeight: '700',
    textAlign: 'center',
    marginTop: spacing.md,
  },
  subtitle: {
    color: colors.textSecondary,
    fontSize: typography.body,
    textAlign: 'center',
    marginTop: spacing.sm,
    marginBottom: spacing.md,
  },
  error: {
    color: colors.danger,
    fontSize: typography.caption,
    textAlign: 'center',
    marginTop: spacing.sm,
  },
});
