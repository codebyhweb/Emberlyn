import React, { useCallback, useEffect, useRef } from 'react';
import {
  Animated,
  Easing,
  StyleSheet,
  Text,
  TouchableOpacity,
  View,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import * as Clipboard from 'expo-clipboard';
import { RootStackParamList } from '../navigation/types';
import { revalidateSession } from '../store/slices/authSlice';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { showToast } from '../store/slices/uiSlice';

type Props = NativeStackScreenProps<RootStackParamList, 'Pairing'>;

// Brand UI font: Plus Jakarta Sans once linked; Android 'sans-serif' / iOS system for now.
const bodyFont = 'PlusJakartaSans_400Regular';

/**
 * Connect space — creator shares the pairing code and waits for their
 * partner. We poll /auth/me so the screen auto-advances the moment the
 * partner joins (RootNavigator switches on `pair`).
 */
export default function PairingScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { spaces, activeSpaceId, pair } = useAppSelector((state) => state.auth);

  const activeSpace = spaces.find((s) => s.id === activeSpaceId) ?? spaces[0] ?? null;
  const spaceCode = activeSpace?.code ?? '';
  const partnerJoined = Boolean(pair);

  // Poll /auth/me while waiting so partner-join is detected automatically.
  const pollRef = useRef<ReturnType<typeof setInterval> | null>(null);
  const refresh = useCallback(() => {
    dispatch(revalidateSession());
  }, [dispatch]);

  useEffect(() => {
    refresh();
    pollRef.current = setInterval(refresh, 4000);
    return () => {
      if (pollRef.current) {
        clearInterval(pollRef.current);
      }
    };
  }, [refresh]);

  // Fade in the screen + pulsing "radar" ring while waiting.
  const fadeAnim = useRef(new Animated.Value(0)).current;
  const pulseAnim = useRef(new Animated.Value(0)).current;

  useEffect(() => {
    Animated.timing(fadeAnim, {
      toValue: 1,
      duration: 500,
      useNativeDriver: true,
    }).start();

    const pulseLoop = Animated.loop(
      Animated.timing(pulseAnim, {
        toValue: 1,
        duration: 2500,
        easing: Easing.out(Easing.cubic),
        useNativeDriver: true,
      }),
    );
    if (!partnerJoined) {
      pulseLoop.start();
    }
    return () => pulseLoop.stop();
  }, [fadeAnim, pulseAnim, partnerJoined]);

  const pulseScale = pulseAnim.interpolate({
    inputRange: [0, 1],
    outputRange: [1, 2.5],
  });
  const pulseOpacity = pulseAnim.interpolate({
    inputRange: [0, 0.5, 1],
    outputRange: [0.8, 0.3, 0],
  });

  // Display code with a friendly space (e.g. "094 382"); copy the raw code.
  const mid = Math.ceil(spaceCode.length / 2);
  const displayCode =
    spaceCode.length > 0
      ? `${spaceCode.slice(0, mid)} ${spaceCode.slice(mid)}`.trim()
      : '------';

  // Keep the code readable inside the fixed 220px box: real codes are 10
  // chars, so drop the font size for longer codes instead of overflowing.
  const codeSizeStyle =
    displayCode.length > 7
      ? { fontSize: 32, letterSpacing: 2 }
      : { fontSize: 46, letterSpacing: 4 };

  const copyCode = async () => {
    if (!spaceCode) {
      return;
    }
    await Clipboard.setStringAsync(spaceCode);
    dispatch(showToast({ type: 'success', message: 'Code copied to clipboard' }));
  };

  const enterApp = () => {
    if (partnerJoined) {
      navigation.replace('MainTabs');
    } else {
      dispatch(showToast({ type: 'success', message: 'Waiting for your partner to connect…' }));
    }
  };

  return (
    <LinearGradient
      colors={['#0B1712', '#08110D', '#070F0B']}
      locations={[0, 0.6, 1]}
      style={styles.container}
    >
      <Animated.View style={[styles.content, { opacity: fadeAnim }]}>
        {/* Header / Back Button */}
        <View style={styles.header}>
          <TouchableOpacity style={styles.backButton} onPress={() => navigation.goBack()} activeOpacity={0.8}>
            <Text style={styles.backButtonText}>‹</Text>
          </TouchableOpacity>
        </View>

        {/* Title Section */}
        <View style={styles.titleContainer}>
          <Text style={styles.title}>Connect space</Text>
          <Text style={styles.subtitle}>
            Share this pairing code with your partner to link your devices.
          </Text>
        </View>

        {/* Code & Radar Section */}
        <View style={styles.radarContainer}>
          {!partnerJoined && (
            <Animated.View
              style={[
                styles.pulseRing,
                { transform: [{ scale: pulseScale }], opacity: pulseOpacity },
              ]}
            />
          )}

          <TouchableOpacity
            activeOpacity={0.85}
            onPress={copyCode}
            style={[styles.codeWrapper, partnerJoined && styles.codeWrapperSuccess]}
          >
            <Text style={[styles.codeText, codeSizeStyle, partnerJoined && styles.codeTextSuccess]}>
              {displayCode}
            </Text>
          </TouchableOpacity>

          <Text style={[styles.statusText, partnerJoined && styles.statusTextSuccess]}>
            {partnerJoined ? 'Partner connected 🌿' : 'Waiting for connection...'}
          </Text>
        </View>

        {/* Dynamic Action Button */}
        <View style={styles.footer}>
          <TouchableOpacity
            activeOpacity={0.8}
            onPress={enterApp}
            style={[
              styles.actionButtonContainer,
              partnerJoined && styles.actionButtonContainerGlow,
            ]}
          >
            {partnerJoined ? (
              <LinearGradient colors={['#10B981', '#059669']} style={styles.actionButton}>
                <Text style={styles.actionButtonTextActive}>Enter Emberlyn</Text>
              </LinearGradient>
            ) : (
              <View style={[styles.actionButton, styles.actionButtonWaiting]}>
                <Text style={styles.actionButtonTextWaiting}>Enter Emberlyn anyway</Text>
              </View>
            )}
          </TouchableOpacity>
        </View>
      </Animated.View>
    </LinearGradient>
  );
}

const styles = StyleSheet.create({
  container: {
    flex: 1,
  },
  content: {
    flex: 1,
    paddingHorizontal: 30,
    paddingTop: 60,
    paddingBottom: 40,
  },
  header: {
    marginBottom: 40,
  },
  backButton: {
    width: 44,
    height: 44,
    borderRadius: 22,
    backgroundColor: 'rgba(255, 255, 255, 0.04)',
    borderWidth: 1,
    borderColor: 'rgba(16, 185, 129, 0.15)',
    justifyContent: 'center',
    alignItems: 'center',
  },
  backButtonText: {
    color: '#DCEFE7',
    fontSize: 28,
    lineHeight: 32,
    marginLeft: -2,
    marginTop: -4,
  },
  titleContainer: {
    marginBottom: 60,
  },
  title: {
    fontFamily: 'InstrumentSerif_400Regular',
    fontSize: 48,
    color: '#F2FBF7',
    letterSpacing: -0.5,
    marginBottom: 12,
  },
  subtitle: {
    fontFamily: bodyFont,
    fontSize: 15,
    color: 'rgba(200, 224, 214, 0.55)',
    lineHeight: 22,
  },
  radarContainer: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 40,
  },
  pulseRing: {
    position: 'absolute',
    width: 140,
    height: 140,
    borderRadius: 70,
    backgroundColor: 'rgba(52, 211, 153, 0.15)',
    borderWidth: 1,
    borderColor: 'rgba(52, 211, 153, 0.3)',
  },
  codeWrapper: {
    width: 220,
    height: 110,
    borderRadius: 24,
    backgroundColor: 'rgba(255, 255, 255, 0.03)',
    borderWidth: 1,
    borderColor: 'rgba(255, 255, 255, 0.06)',
    justifyContent: 'center',
    alignItems: 'center',
    marginBottom: 24,
    zIndex: 2,
  },
  codeWrapperSuccess: {
    backgroundColor: 'rgba(52, 211, 153, 0.08)',
    borderColor: 'rgba(52, 211, 153, 0.4)',
  },
  codeText: {
    fontFamily: 'InstrumentSerif_400Regular',
    fontSize: 46,
    color: '#EAF6F0',
    letterSpacing: 4,
  },
  codeTextSuccess: {
    color: '#34D399',
  },
  statusText: {
    fontFamily: bodyFont,
    fontSize: 14,
    color: 'rgba(200, 224, 214, 0.4)',
    fontWeight: '500',
  },
  statusTextSuccess: {
    color: '#34D399',
  },
  footer: {
    marginTop: 'auto',
  },
  actionButtonContainer: {
    width: '100%',
  },
  actionButtonContainerGlow: {
    shadowColor: '#10B981',
    shadowOffset: { width: 0, height: 10 },
    shadowOpacity: 0.6,
    shadowRadius: 15,
    elevation: 8,
  },
  actionButton: {
    width: '100%',
    paddingVertical: 17,
    borderRadius: 18,
    alignItems: 'center',
    justifyContent: 'center',
  },
  actionButtonWaiting: {
    backgroundColor: 'rgba(255, 255, 255, 0.05)',
  },
  actionButtonTextWaiting: {
    color: 'rgba(200, 224, 214, 0.7)',
    fontWeight: '700',
    fontSize: 16,
    fontFamily: bodyFont,
  },
  actionButtonTextActive: {
    color: '#04120C',
    fontWeight: '700',
    fontSize: 16,
    fontFamily: bodyFont,
  },
});

