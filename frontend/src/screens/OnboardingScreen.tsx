import React, { useEffect, useRef } from 'react';
import {
  Animated,
  Easing,
  Pressable,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import { LinearGradient } from 'expo-linear-gradient';
import EmberlynLogoMark from '../components/EmberlynLogoMark';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { brand, colors, radius, typography } from '../theme';

type Props = NativeStackScreenProps<RootStackParamList, 'Onboarding'>;

/**
 * Emberlyn onboarding — welcome screen.
 * Floating brand mark, serif wordmark, tagline, description,
 * a primary "Create account" CTA and an outline "Log in" button.
 */
export default function OnboardingScreen({ navigation }: Props) {
  const float = useRef(new Animated.Value(0)).current;

  useEffect(() => {
    const loop = Animated.loop(
      Animated.sequence([
        Animated.timing(float, {
          toValue: 1,
          duration: 2500,
          easing: Easing.inOut(Easing.ease),
          useNativeDriver: true,
        }),
        Animated.timing(float, {
          toValue: 0,
          duration: 2500,
          easing: Easing.inOut(Easing.ease),
          useNativeDriver: true,
        }),
      ]),
    );
    loop.start();
    return () => loop.stop();
  }, [float]);

  const translateY = float.interpolate({ inputRange: [0, 1], outputRange: [0, -6] });

  return (
    <Screen style={styles.overlay}>
      <LinearGradient
        colors={['rgba(16,185,129,0.16)', 'rgba(7,16,12,0)', 'rgba(5,150,105,0.12)']}
        locations={[0, 0.55, 1]}
        style={StyleSheet.absoluteFill}
      />
      <View style={styles.content}>
        <Animated.View style={[styles.orbWrap, { transform: [{ translateY }] }]}>
          <EmberlynLogoMark size={128} />
        </Animated.View>

        <Text style={styles.wordmark}>Emberlyn</Text>
        <Text style={styles.tagline}>The moments between us.</Text>
        <Text style={styles.description}>
          A private space for two — where you talk, remember, and grow, together.
        </Text>

        <View style={styles.spacer} />

        <Pressable
          onPress={() => navigation.navigate('Register')}
          style={({ pressed }) => [styles.ctaPrimary, pressed && styles.ctaPressed]}
        >
          <LinearGradient colors={brand.gradient} style={styles.ctaPrimaryGradient}>
            <Text style={styles.ctaPrimaryText}>Create account</Text>
          </LinearGradient>
        </Pressable>

        <Pressable
          onPress={() => navigation.navigate('Login')}
          style={({ pressed }) => [styles.ctaOutline, pressed && styles.ctaPressed]}
        >
          <Text style={styles.ctaOutlineText}>Log in</Text>
        </Pressable>
      </View>
    </Screen>
  );
}

const styles = StyleSheet.create({
  overlay: {
    flex: 1,
    backgroundColor: colors.background,
  },
  content: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    textAlign: 'center',
    paddingHorizontal: 34,
    paddingVertical: 40,
  },
  orbWrap: {
    width: 128,
    height: 128,
    marginBottom: 40,
    alignItems: 'center',
    justifyContent: 'center',
  },
  wordmark: {
    fontFamily: typography.serif,
    fontSize: 64,
    lineHeight: 60,
    color: colors.textPrimary,
    letterSpacing: -0.5,
  },
  tagline: {
    fontFamily: typography.serifItalic,
    fontStyle: 'italic',
    fontSize: 22,
    color: 'rgba(163,214,193,0.85)',
    marginTop: 14,
  },
  description: {
    color: 'rgba(200,224,214,0.55)',
    fontSize: 14.5,
    lineHeight: 23,
    maxWidth: 280,
    textAlign: 'center',
    marginTop: 30,
  },
  spacer: {
    flex: 1,
    minHeight: 40,
  },
  ctaPrimary: {
    width: '100%',
    borderRadius: radius.lg,
    overflow: 'hidden',
  },
  ctaPrimaryGradient: {
    paddingVertical: 17,
    alignItems: 'center',
    borderRadius: radius.lg,
    shadowColor: colors.accent,
    shadowOpacity: 0.6,
    shadowRadius: 30,
    shadowOffset: { width: 0, height: 10 },
    elevation: 6,
  },
  ctaPrimaryText: {
    color: '#04120C',
    fontWeight: '700',
    fontSize: 16,
  },
  ctaOutline: {
    width: '100%',
    paddingVertical: 16,
    marginTop: 12,
    borderWidth: 1,
    borderColor: 'rgba(16,185,129,0.3)',
    borderRadius: radius.lg,
    backgroundColor: 'rgba(255,255,255,0.04)',
    alignItems: 'center',
  },
  ctaOutlineText: {
    color: colors.accent,
    fontWeight: '700',
    fontSize: 15,
  },
  ctaPressed: {
    opacity: 0.9,
    transform: [{ scale: 0.99 }],
  },
});

