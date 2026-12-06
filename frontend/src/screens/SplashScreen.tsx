import React from 'react';
import { ActivityIndicator, StyleSheet, Text, View } from 'react-native';
import Screen from '../components/Screen';
import Logo from '../components/Logo';
import { colors, typography } from '../theme';

export default function SplashScreen() {
  return (
    <Screen>
      <View style={styles.wrap}>
        <Logo />
        <ActivityIndicator color={colors.accent} style={styles.loader} />
        <Text style={styles.hint}>Preparing your moments…</Text>
      </View>
    </Screen>
  );
}

const styles = StyleSheet.create({
  wrap: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  loader: {
    marginTop: 24,
  },
  hint: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 12,
  },
});
