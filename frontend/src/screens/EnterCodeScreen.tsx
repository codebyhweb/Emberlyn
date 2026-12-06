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
import { joinSpace } from '../store/slices/authSlice';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { showToast } from '../store/slices/uiSlice';

type Props = NativeStackScreenProps<RootStackParamList, 'EnterCode'>;

/** Join a space with a code — new brand UI. */
export default function EnterCodeScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { status, error } = useAppSelector((state) => state.auth);
  const loading = status === 'loading';

  const [code, setCode] = useState('');
  const [focused, setFocused] = useState(false);

  useEffect(() => {
    if (error) {
      dispatch(showToast({ type: 'error', message: error }));
    }
  }, [error, dispatch]);

  const canSubmit = code.trim().length >= 6;

  const onSubmit = async () => {
    if (!canSubmit || loading) {
      return;
    }
    try {
      await dispatch(joinSpace(code.trim().toUpperCase())).unwrap();
      navigation.replace('MainTabs');
    } catch {
      // error toast handled by the effect above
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

          <Text style={styles.title}>Join your space</Text>
          <Text style={styles.subtitle}>
            Enter the code your partner shared with you to join their space.
          </Text>

          <Text style={styles.label}>Pairing code</Text>
          <TextInput
            style={[styles.input, focused && styles.inputFocused]}
            value={code}
            onChangeText={(t) => setCode(t.toUpperCase())}
            onFocus={() => setFocused(true)}
            onBlur={() => setFocused(false)}
            placeholder="ENTER CODE"
            placeholderTextColor="rgba(200, 224, 214, 0.3)"
            autoCapitalize="characters"
            autoCorrect={false}
            maxLength={20}
            selectionColor="#34D399"
            keyboardAppearance="dark"
          />
          <Text style={styles.hint}>Example: KX7M2P9Q4R</Text>

          <View style={styles.footer}>
            <Pressable
              onPress={onSubmit}
              disabled={!canSubmit || loading}
              style={({ pressed }) => [
                styles.ctaWrap,
                (!canSubmit || loading) && styles.ctaDisabled,
                pressed && styles.ctaPressed,
              ]}
            >
              <LinearGradient colors={['#10B981', '#059669']} style={styles.cta}>
                <Text style={styles.ctaText}>{loading ? 'Joining…' : 'Join your space'}</Text>
              </LinearGradient>
            </Pressable>

            <View style={styles.toggleContainer}>
              <Text style={styles.toggleText}>Wrong screen? </Text>
              <TouchableOpacity onPress={() => navigation.goBack()}>
                <Text style={styles.toggleActionText}>Go back</Text>
              </TouchableOpacity>
            </View>
          </View>
        </ScrollView>
      </LinearGradient>
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  flex: {
    flex: 1,
    backgroundColor: '#07100C',
  },
  content: {
    flexGrow: 1,
    paddingHorizontal: 34,
    paddingTop: 60,
    paddingBottom: 40,
  },
  header: {
    marginBottom: 26,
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
  markWrap: {
    marginBottom: 22,
  },
  title: {
    fontFamily: 'InstrumentSerif_400Regular',
    fontSize: 34,
    lineHeight: 38,
    color: '#F2FBF7',
    letterSpacing: -0.5,
    marginBottom: 14,
  },
  subtitle: {
    color: 'rgba(200, 224, 214, 0.55)',
    fontSize: 14.5,
    lineHeight: 23,
    marginBottom: 28,
  },
  label: {
    fontSize: 12,
    letterSpacing: 1.5,
    textTransform: 'uppercase',
    color: 'rgba(163, 214, 193, 0.7)',
    marginBottom: 8,
  },
  input: {
    backgroundColor: 'rgba(255, 255, 255, 0.06)',
    borderWidth: 1,
    borderColor: 'rgba(255, 255, 255, 0.1)',
    borderRadius: 16,
    paddingVertical: 15,
    paddingHorizontal: 16,
    color: '#EEF7F2',
    fontSize: 15,
    fontWeight: '700',
    letterSpacing: 3,
  },
  inputFocused: {
    borderColor: 'rgba(52, 211, 153, 0.5)',
    backgroundColor: 'rgba(52, 211, 153, 0.05)',
  },
  hint: {
    color: 'rgba(200, 224, 214, 0.4)',
    fontSize: 13,
    marginTop: 10,
  },
  footer: {
    marginTop: 'auto',
    paddingTop: 40,
  },
  ctaWrap: {
    width: '100%',
    borderRadius: 18,
    overflow: 'hidden',
    shadowColor: '#10B981',
    shadowOffset: { width: 0, height: 10 },
    shadowOpacity: 0.6,
    shadowRadius: 15,
    elevation: 8,
  },
  cta: {
    width: '100%',
    paddingVertical: 17,
    borderRadius: 18,
    alignItems: 'center',
    justifyContent: 'center',
  },
  ctaText: {
    color: '#04120C',
    fontWeight: '700',
    fontSize: 16,
  },
  ctaPressed: {
    opacity: 0.9,
  },
  ctaDisabled: {
    opacity: 0.5,
  },
  toggleContainer: {
    flexDirection: 'row',
    justifyContent: 'center',
    alignItems: 'center',
    marginTop: 16,
  },
  toggleText: {
    color: 'rgba(200, 224, 214, 0.45)',
    fontSize: 13,
  },
  toggleActionText: {
    color: '#34D399',
    fontSize: 13,
    fontWeight: '700',
  },
});
