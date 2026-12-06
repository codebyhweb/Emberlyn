import React from 'react';
import { StyleSheet } from 'react-native';
import { MaterialCommunityIcons } from '@expo/vector-icons';
import { createBottomTabNavigator } from '@react-navigation/bottom-tabs';
import ChatListScreen from '../screens/ChatListScreen';
import EmotionalDashboardScreen from '../screens/EmotionalDashboardScreen';
import HomeScreen from '../screens/HomeScreen';
import MomentsListScreen from '../screens/MomentsListScreen';
import SpaceScreen from '../screens/SpaceScreen';
import { colors, typography } from '../theme';
import { MainTabParamList } from './types';

const Tab = createBottomTabNavigator<MainTabParamList>();

type IconName = keyof typeof MaterialCommunityIcons.glyphMap;

const TAB_ICONS: Record<keyof MainTabParamList, { active: IconName; inactive: IconName }> = {
  Home: { active: 'home-variant', inactive: 'home-variant-outline' },
  Moments: { active: 'camera-outline', inactive: 'camera-outline' },
  Feel: { active: 'heart-pulse', inactive: 'heart-pulse' },
  Chat: { active: 'message-processing', inactive: 'message-processing-outline' },
  Space: { active: 'dots-grid', inactive: 'dots-grid' },
};

export default function MainTabs() {
  return (
    <Tab.Navigator
      screenOptions={({ route }) => ({
        headerShown: false,
        tabBarActiveTintColor: colors.accent,
        tabBarInactiveTintColor: 'rgba(200,224,214,0.45)',
        tabBarStyle: styles.tabBar,
        tabBarLabelStyle: styles.tabLabel,
        tabBarIcon: ({ focused, color, size }) => {
          const icons = TAB_ICONS[route.name as keyof MainTabParamList];
          return (
            <MaterialCommunityIcons
              name={focused ? icons.active : icons.inactive}
              size={size}
              color={color}
            />
          );
        },
      })}
    >
      <Tab.Screen name="Home" component={HomeScreen} />
      <Tab.Screen name="Moments" component={MomentsListScreen} />
      <Tab.Screen name="Feel" component={EmotionalDashboardScreen} />
      <Tab.Screen name="Chat" component={ChatListScreen} />
      <Tab.Screen name="Space" component={SpaceScreen} />
    </Tab.Navigator>
  );
}

const styles = StyleSheet.create({
  tabBar: {
    display: 'none',
    backgroundColor: '#0A1510',
    borderTopColor: 'rgba(16,185,129,0.15)',
    borderTopWidth: 1,
    height: 64,
    paddingTop: 6,
    paddingBottom: 8,
  },
  tabLabel: {
    fontSize: 11,
    fontWeight: '600',
  },
});
