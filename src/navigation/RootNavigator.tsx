import React from 'react';
import { DefaultTheme, NavigationContainer, Theme } from '@react-navigation/native';
import { createNativeStackNavigator } from '@react-navigation/native-stack';
import AIHomeScreen from '../screens/AIHomeScreen';
import AnalyticsDashboardScreen from '../screens/AnalyticsDashboardScreen';
import AIChatScreen from '../screens/AIChatScreen';
import AIChatThreadScreen from '../screens/AIChatThreadScreen';
import AIInsightsScreen from '../screens/AIInsightsScreen';
import AIMemoryCenterScreen from '../screens/AIMemoryCenterScreen';
import BillsScreen from '../screens/BillsScreen';
import BucketListScreen from '../screens/BucketListScreen';
import BudgetScreen from '../screens/BudgetScreen';
import CalendarScreen from '../screens/CalendarScreen';
import ChatListScreen from '../screens/ChatListScreen';
import ChatScreen from '../screens/ChatScreen';
import CollectionDetailsScreen from '../screens/CollectionDetailsScreen';
import CollectionsScreen from '../screens/CollectionsScreen';
import CreateMomentScreen from '../screens/CreateMomentScreen';
import EmotionalDashboardScreen from '../screens/EmotionalDashboardScreen';
import ExpensesScreen from '../screens/ExpensesScreen';
import FinanceDashboardScreen from '../screens/FinanceDashboardScreen';
import FinanceReportsScreen from '../screens/FinanceReportsScreen';
import GoalsScreen from '../screens/GoalsScreen';
import HabitTrackerScreen from '../screens/HabitTrackerScreen';
import HomeScreen from '../screens/HomeScreen';
import InsightsScreen from '../screens/InsightsScreen';
import LoginScreen from '../screens/LoginScreen';
import RegisterScreen from '../screens/RegisterScreen';
import MediaViewerScreen from '../screens/MediaViewerScreen';
import MomentDetailsScreen from '../screens/MomentDetailsScreen';
import MomentsListScreen from '../screens/MomentsListScreen';
import MoodCheckInScreen from '../screens/MoodCheckInScreen';
import MoodHistoryScreen from '../screens/MoodHistoryScreen';
import NotificationCenterScreen from '../screens/NotificationCenterScreen';
import NotificationDetailScreen from '../screens/NotificationDetailScreen';
import NotificationSettingsScreen from '../screens/NotificationSettingsScreen';
import EngagementDashboardScreen from '../screens/EngagementDashboardScreen';
import PairingScreen from '../screens/PairingScreen';
import OnboardingScreen from '../screens/OnboardingScreen';
import CreateSpaceScreen from '../screens/CreateSpaceScreen';
import EnterCodeScreen from '../screens/EnterCodeScreen';
import SpacesScreen from '../screens/SpacesScreen';
import SpaceSettingsScreen from '../screens/SpaceSettingsScreen';
import PlannerDashboardScreen from '../screens/PlannerDashboardScreen';
import ReferralScreen from '../screens/ReferralScreen';
import SavingsScreen from '../screens/SavingsScreen';
import SplashScreen from '../screens/SplashScreen';
import SubscriptionScreen from '../screens/SubscriptionScreen';
import TasksScreen from '../screens/TasksScreen';
import VaultFolderScreen from '../screens/VaultFolderScreen';
import VaultHomeScreen from '../screens/VaultHomeScreen';
import VaultItemViewerScreen from '../screens/VaultItemViewerScreen';
import VaultLogsScreen from '../screens/VaultLogsScreen';
import VaultUnlockScreen from '../screens/VaultUnlockScreen';
import VaultUploadScreen from '../screens/VaultUploadScreen';
import { useAppSelector } from '../store/hooks';
import { colors } from '../theme';
import { RootStackParamList } from './types';
import MainTabs from './MainTabs';
import ToastHost from '../components/ToastHost';

const Stack = createNativeStackNavigator<RootStackParamList>();

const navTheme: Theme = {
  ...DefaultTheme,
  colors: {
    ...DefaultTheme.colors,
    background: colors.background,
    card: colors.surface,
    text: colors.textPrimary,
    primary: colors.accent,
    border: colors.border,
  },
};

/**
 * Auth-aware navigation (multi-space model):
 *  - !sessionChecked -> Splash (session restore in progress)
 *  - unauthenticated -> Onboarding / Login / Register / CreateSpace / EnterCode
 *  - authenticated, 0 spaces    -> Spaces (create / join a space)
 *  - authenticated, 1 space, no partner yet -> Pairing (share code, wait)
 *  - authenticated, many spaces -> Spaces (picker)
 *  - authenticated, active space has partner -> MainTabs
 */
export default function RootNavigator() {
  const { user, spaces, pair, sessionChecked } = useAppSelector((state) => state.auth);

  const needsSpaceFlow = user !== null && spaces.length === 0;
  const needsPicker = user !== null && spaces.length > 1;

  return (
    <>
      <NavigationContainer theme={navTheme}>
      <Stack.Navigator screenOptions={{ headerShown: false }}>
        {!sessionChecked ? (
          <Stack.Screen name="Splash" component={SplashScreen} />
        ) : !user ? (
          <>
            <Stack.Screen name="Onboarding" component={OnboardingScreen} />
            <Stack.Screen name="CreateSpace" component={CreateSpaceScreen} />
            <Stack.Screen name="EnterCode" component={EnterCodeScreen} />
            <Stack.Screen name="Login" component={LoginScreen} />
            <Stack.Screen name="Register" component={RegisterScreen} />
          </>
        ) : needsSpaceFlow || needsPicker ? (
          <>
            <Stack.Screen name="Spaces" component={SpacesScreen} />
            <Stack.Screen name="CreateSpace" component={CreateSpaceScreen} />
            <Stack.Screen name="EnterCode" component={EnterCodeScreen} />
          </>
        ) : !pair ? (
          <Stack.Screen name="Pairing" component={PairingScreen} />
        ) : (
          <>
            <Stack.Screen name="MainTabs" component={MainTabs} />
            <Stack.Screen name="Chat" component={ChatScreen} />
            <Stack.Screen
              name="MediaViewer"
              component={MediaViewerScreen}
              options={{ presentation: 'fullScreenModal' }}
            />
            <Stack.Screen name="CreateMoment" component={CreateMomentScreen} />
            <Stack.Screen name="MomentDetails" component={MomentDetailsScreen} />
            <Stack.Screen name="Collections" component={CollectionsScreen} />
            <Stack.Screen name="CollectionDetails" component={CollectionDetailsScreen} />
            <Stack.Screen name="MoodCheckIn" component={MoodCheckInScreen} />
            <Stack.Screen name="MoodHistory" component={MoodHistoryScreen} />
            <Stack.Screen name="Insights" component={InsightsScreen} />
            <Stack.Screen name="Planner" component={PlannerDashboardScreen} />
            <Stack.Screen name="Tasks" component={TasksScreen} />
            <Stack.Screen name="Calendar" component={CalendarScreen} />
            <Stack.Screen name="Goals" component={GoalsScreen} />
            <Stack.Screen name="BucketList" component={BucketListScreen} />
            <Stack.Screen name="Habits" component={HabitTrackerScreen} />
            <Stack.Screen name="Finance" component={FinanceDashboardScreen} />
            <Stack.Screen name="Expenses" component={ExpensesScreen} />
            <Stack.Screen name="Budgets" component={BudgetScreen} />
            <Stack.Screen name="Savings" component={SavingsScreen} />
            <Stack.Screen name="Bills" component={BillsScreen} />
            <Stack.Screen name="FinanceReports" component={FinanceReportsScreen} />
            <Stack.Screen name="AI" component={AIHomeScreen} />
            <Stack.Screen name="AIChat" component={AIChatScreen} />
            <Stack.Screen name="AIChatThread" component={AIChatThreadScreen} />
            <Stack.Screen name="AIInsights" component={AIInsightsScreen} />
            <Stack.Screen name="AIMemoryCenter" component={AIMemoryCenterScreen} />
            <Stack.Screen name="Vault" component={VaultHomeScreen} />
            <Stack.Screen name="VaultFolder" component={VaultFolderScreen} />
            <Stack.Screen name="VaultItemViewer" component={VaultItemViewerScreen} />
            <Stack.Screen name="VaultUpload" component={VaultUploadScreen} />
            <Stack.Screen name="VaultUnlock" component={VaultUnlockScreen} />
            <Stack.Screen name="VaultLogs" component={VaultLogsScreen} />
            <Stack.Screen name="Notifications" component={NotificationCenterScreen} />
            <Stack.Screen name="SpaceSettings" component={SpaceSettingsScreen} />
            <Stack.Screen name="NotificationDetail" component={NotificationDetailScreen} />
            <Stack.Screen name="Engagement" component={EngagementDashboardScreen} />
            <Stack.Screen name="NotificationSettings" component={NotificationSettingsScreen} />
            <Stack.Screen name="Analytics" component={AnalyticsDashboardScreen} />
            <Stack.Screen name="Subscription" component={SubscriptionScreen} />
            <Stack.Screen name="Referral" component={ReferralScreen} />
          </>
        )}
      </Stack.Navigator>
      </NavigationContainer>
      <ToastHost />
    </>
  );
}
