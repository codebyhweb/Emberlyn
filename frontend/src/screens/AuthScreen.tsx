import React, { useEffect, useState } from 'react';
import {
  StyleSheet,
  Text,
  View,
  TextInput,
  TouchableOpacity,
  KeyboardAvoidingView,
  Platform,
  TouchableWithoutFeedback,
  Keyboard,
  ActivityIndicator,
  ScrollView,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { MaterialCommunityIcons } from '@expo/vector-icons';
import { login, register } from '../store/slices/authSlice';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { showToast } from '../store/slices/uiSlice';

interface AuthScreenProps {
  mode: 'login' | 'register';
  onBack: () => void;
  onSwitchMode: () => void;
}

// Brand UI font: Plus Jakarta Sans once linked; Android 'sans-serif' / iOS system for now.
const bodyFont = 'PlusJakartaSans_400Regular';

export default function AuthScreen({ mode, onBack, onSwitchMode }: AuthScreenProps) {
  const dispatch = useAppDispatch();
  const { status, error } = useAppSelector((state) => state.auth);
  const loading = status === 'loading';

  // Form state
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [focusedInput, setFocusedInput] = useState<'name' | 'email' | 'password' | null>(null);

  const isLogin = mode === 'login';

  useEffect(() => {
    if (error) {
      dispatch(showToast({ type: 'error', message: error }));
    }
  }, [error, dispatch]);

  const onSubmit = async () => {
    if (loading) {
      return;
    }
    try {
      if (isLogin) {
        if (!email.trim() || !password) {
          return;
        }
        await dispatch(login({ email: email.trim(), password })).unwrap();
      } else {
        if (!name.trim() || !email.trim() || !password) {
          return;
        }
        await dispatch(
          register({
            name: name.trim(),
            email: email.trim(),
            password,
            password_confirmation: password,
          }),
        ).unwrap();
      }
      dispatch(
        showToast({
          type: 'success',
          message: isLogin ? 'Welcome back to Emberlyn' : 'Your space is ready',
        }),
      );
    } catch {
      // The auth error is surfaced as an error toast via the `error` effect above.
    }
  };

  return (
    <TouchableWithoutFeedback onPress={Keyboard.dismiss}>
      <LinearGradient
        colors={['#0B1712', '#08110D', '#070F0B']}
        locations={[0, 0.6, 1]}
        style={styles.container}
      >
        <KeyboardAvoidingView
          behavior={Platform.OS === 'ios' ? 'padding' : 'height'}
          style={styles.keyboardView}
        >
          <ScrollView
            style={styles.content}
            contentContainerStyle={styles.contentInner}
            keyboardShouldPersistTaps="handled"
            showsVerticalScrollIndicator={false}
          >
            {/* Header / Back Button */}
            <View style={styles.header}>
              <TouchableOpacity style={styles.backButton} onPress={onBack} activeOpacity={0.8}>
                <Text style={styles.backButtonText}>‹</Text>
              </TouchableOpacity>
            </View>

            {/* Title Section */}
            <View style={styles.titleContainer}>
              <Text style={styles.title}>
                {isLogin ? 'Welcome back' : 'Create space'}
              </Text>
              <Text style={styles.subtitle}>
                {isLogin
                  ? 'Pick up right where you left off.'
                  : 'Start your private space for two.'}
              </Text>
            </View>

            {/* Form Inputs */}
            <View style={styles.formContainer}>
              {!isLogin && (
                <View style={styles.field}>
                  <Text style={styles.inputLabel}>First Name</Text>
                  <View style={[
                    styles.inputWrapper,
                    focusedInput === 'name' && styles.inputWrapperFocused,
                  ]}>
                    <TextInput
                      style={styles.input}
                      placeholder="e.g. Sam"
                      placeholderTextColor="rgba(200, 224, 214, 0.3)"
                      value={name}
                      onChangeText={setName}
                      onFocus={() => setFocusedInput('name')}
                      onBlur={() => setFocusedInput(null)}
                      keyboardAppearance="dark"
                    />
                  </View>
                </View>
              )}

              <View style={styles.field}>
                <Text style={styles.inputLabel}>Email Address</Text>
                <View style={[
                  styles.inputWrapper,
                  focusedInput === 'email' && styles.inputWrapperFocused,
                ]}>
                  <TextInput
                    style={styles.input}
                    placeholder="you@example.com"
                    placeholderTextColor="rgba(200, 224, 214, 0.3)"
                    value={email}
                    onChangeText={setEmail}
                    onFocus={() => setFocusedInput('email')}
                    onBlur={() => setFocusedInput(null)}
                    keyboardType="email-address"
                    autoCapitalize="none"
                    keyboardAppearance="dark"
                  />
                </View>
              </View>

              <View style={styles.field}>
                <Text style={styles.inputLabel}>Password</Text>
                <View style={[
                  styles.inputWrapper,
                  focusedInput === 'password' && styles.inputWrapperFocused,
                ]}>
                  <TextInput
                    style={styles.input}
                    placeholder="••••••••"
                    placeholderTextColor="rgba(200, 224, 214, 0.3)"
                    value={password}
                    onChangeText={setPassword}
                    onFocus={() => setFocusedInput('password')}
                    onBlur={() => setFocusedInput(null)}
                    secureTextEntry={!showPassword}
                    keyboardAppearance="dark"
                  />
                  <TouchableOpacity
                    style={styles.eyeButton}
                    onPress={() => setShowPassword((s) => !s)}
                    hitSlop={10}
                    accessibilityRole="button"
                    accessibilityLabel={showPassword ? 'Hide password' : 'Show password'}
                  >
                    <MaterialCommunityIcons
                      name={showPassword ? 'eye-off-outline' : 'eye-outline'}
                      size={20}
                      color="rgba(200, 224, 214, 0.5)"
                    />
                  </TouchableOpacity>
                </View>
              </View>

              {isLogin && (
                <TouchableOpacity style={styles.forgotPassword}>
                  <Text style={styles.forgotPasswordText}>Forgot password?</Text>
                </TouchableOpacity>
              )}
            </View>

            {/* Action Button */}
            <View style={styles.footer}>
              <TouchableOpacity activeOpacity={0.8} style={styles.submitButtonWrapper} onPress={onSubmit} disabled={loading}>
                <LinearGradient
                  colors={['#10B981', '#059669']}
                  style={styles.submitButton}
                >
                  {loading ? (
                    <ActivityIndicator color="#04120C" />
                  ) : (
                    <Text style={styles.submitButtonText}>
                      {isLogin ? 'Log in' : 'Continue'}
                    </Text>
                  )}
                </LinearGradient>
              </TouchableOpacity>

              {/* Toggle Mode */}
              <View style={styles.toggleContainer}>
                <Text style={styles.toggleText}>
                  {isLogin ? "Don't have an account? " : 'Already have an account? '}
                </Text>
                <TouchableOpacity onPress={onSwitchMode}>
                  <Text style={styles.toggleActionText}>
                    {isLogin ? 'Create one' : 'Log in'}
                  </Text>
                </TouchableOpacity>
              </View>
            </View>
          </ScrollView>
        </KeyboardAvoidingView>
      </LinearGradient>
    </TouchableWithoutFeedback>
  );
}

const styles = StyleSheet.create({
  container: {
    flex: 1,
  },
  keyboardView: {
    flex: 1,
  },
  content: {
    flex: 1,
  },
  contentInner: {
    flexGrow: 1,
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
    marginBottom: 40,
  },
  title: {
    fontFamily: 'InstrumentSerif_400Regular',
    fontSize: 48,
    color: '#F2FBF7',
    letterSpacing: -0.5,
    marginBottom: 12,
  },
  subtitle: {
    fontFamily: bodyFont, // Use 'PlusJakartaSans' if linked
    fontSize: 15,
    color: 'rgba(200, 224, 214, 0.55)',
    lineHeight: 22,
  },
  formContainer: {
    gap: 20,
  },
  field: {
    gap: 8,
  },
  inputWrapper: {
    position: 'relative',
    backgroundColor: 'rgba(255, 255, 255, 0.03)',
    borderRadius: 18,
    borderWidth: 1,
    borderColor: 'rgba(255, 255, 255, 0.06)',
    paddingHorizontal: 20,
    paddingVertical: 12,
  },
  inputWrapperFocused: {
    borderColor: 'rgba(52, 211, 153, 0.5)',
    backgroundColor: 'rgba(52, 211, 153, 0.05)',
  },
  inputLabel: {
    fontFamily: bodyFont,
    fontSize: 12,
    color: 'rgba(163, 214, 193, 0.7)',
    marginBottom: 4,
    textTransform: 'uppercase',
    letterSpacing: 0.5,
  },
  input: {
    fontFamily: bodyFont,
    fontSize: 16,
    color: '#EAF6F0',
    height: 32,
    padding: 0,
    paddingRight: 44,
  },
  eyeButton: {
    position: 'absolute',
    right: 14,
    top: 0,
    bottom: 0,
    justifyContent: 'center',
  },
  forgotPassword: {
    alignSelf: 'flex-end',
    marginTop: -4,
  },
  forgotPasswordText: {
    color: '#34D399',
    fontFamily: bodyFont,
    fontSize: 13,
    fontWeight: '600',
  },
  footer: {
    marginTop: 'auto',
    paddingTop: 40,
  },
  submitButtonWrapper: {
    width: '100%',
    shadowColor: '#10B981',
    shadowOffset: { width: 0, height: 10 },
    shadowOpacity: 0.6,
    shadowRadius: 15,
    elevation: 8,
    marginBottom: 24,
  },
  submitButton: {
    width: '100%',
    paddingVertical: 17,
    borderRadius: 18,
    alignItems: 'center',
  },
  submitButtonText: {
    color: '#04120C',
    fontWeight: '700',
    fontSize: 16,
    fontFamily: bodyFont,
  },
  toggleContainer: {
    flexDirection: 'row',
    justifyContent: 'center',
    alignItems: 'center',
  },
  toggleText: {
    color: 'rgba(200, 224, 214, 0.55)',
    fontSize: 14,
    fontFamily: bodyFont,
  },
  toggleActionText: {
    color: '#34D399',
    fontSize: 14,
    fontWeight: '700',
    fontFamily: bodyFont,
  },
});
