import React, { useEffect, useRef } from 'react';
import { Animated, Easing, StyleSheet, Text, View } from 'react-native';
import { MaterialCommunityIcons } from '@expo/vector-icons';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { dismissToast, ToastMessage } from '../store/slices/uiSlice';

const TOAST_DURATION = 3500;

function ToastView({ toast }: { toast: ToastMessage }) {
  const anim = useRef(new Animated.Value(0)).current;

  useEffect(() => {
    Animated.timing(anim, {
      toValue: 1,
      duration: 260,
      easing: Easing.out(Easing.ease),
      useNativeDriver: true,
    }).start();
  }, [anim]);

  const isError = toast.type === 'error';
  const icon = isError ? 'alert-circle' : 'check-circle';
  const iconColor = isError ? '#F87171' : '#34D399';

  return (
    <Animated.View
      style={[
        styles.toast,
        {
          backgroundColor: isError ? 'rgba(248,113,113,0.14)' : 'rgba(16,185,129,0.14)',
          borderColor: isError ? 'rgba(248,113,113,0.4)' : 'rgba(52,211,153,0.4)',
          opacity: anim,
          transform: [
            { translateY: anim.interpolate({ inputRange: [0, 1], outputRange: [-24, 0] }) },
          ],
        },
      ]}
    >
      <MaterialCommunityIcons name={icon} size={20} color={iconColor} />
      <Text style={styles.message}>{toast.message}</Text>
    </Animated.View>
  );
}

/**
 * Global message alert host — renders error/success toasts in the top-right
 * corner of the screen and auto-dismisses them after a few seconds.
 */
export default function ToastHost() {
  const toasts = useAppSelector((state) => state.ui.toasts);
  const dispatch = useAppDispatch();
  const timers = useRef<Record<number, ReturnType<typeof setTimeout>>>({});

  useEffect(() => {
    toasts.forEach((toast) => {
      if (!timers.current[toast.id]) {
        timers.current[toast.id] = setTimeout(() => {
          dispatch(dismissToast(toast.id));
          delete timers.current[toast.id];
        }, TOAST_DURATION);
      }
    });
  }, [toasts, dispatch]);

  if (toasts.length === 0) {
    return null;
  }

  return (
    <View style={styles.host} pointerEvents="box-none">
      {toasts.map((toast) => (
        <ToastView key={toast.id} toast={toast} />
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  host: {
    position: 'absolute',
    top: 58,
    right: 16,
    left: 16,
    alignItems: 'flex-end',
    zIndex: 1000,
    elevation: 10,
  },
  toast: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    maxWidth: 340,
    paddingVertical: 14,
    paddingHorizontal: 16,
    borderRadius: 16,
    borderWidth: 1,
    marginBottom: 8,
    shadowColor: '#000',
    shadowOpacity: 0.4,
    shadowRadius: 12,
    shadowOffset: { width: 0, height: 6 },
    elevation: 8,
  },
  message: {
    color: '#F2FBF7',
    fontSize: 14,
    lineHeight: 20,
    flexShrink: 1,
  },
});
