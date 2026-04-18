import SwiftUI

struct AccountView: View {
    @EnvironmentObject var authManager: AuthManager
    @State private var showLogoutAlert = false
    
    var body: some View {
        NavigationStack {
            Group {
                if authManager.isAuthenticated {
                    List {
                        Section {
                            HStack(spacing: 16) {
                                Circle()
                                    .fill(Color.lhRed)
                                    .frame(width: 60, height: 60)
                                    .overlay {
                                        Text(authManager.currentUser?.displayName.prefix(1).uppercased() ?? "U")
                                            .font(.title)
                                            .fontWeight(.bold)
                                            .foregroundColor(.white)
                                    }
                                
                                VStack(alignment: .leading, spacing: 4) {
                                    Text(authManager.currentUser?.displayName ?? "User")
                                        .font(.headline)
                                        .foregroundColor(.white)
                                    
                                    Text(authManager.currentUser?.email ?? "")
                                        .font(.subheadline)
                                        .foregroundColor(.gray)
                                }
                            }
                            .padding(.vertical, 8)
                        }
                        .listRowBackground(Color.lhCardBackground)
                        
                        Section("Subscription") {
                            HStack {
                                Text("Plan")
                                Spacer()
                                Text(authManager.currentUser?.subscription?.plan.displayName ?? "Free")
                                    .foregroundColor(.gray)
                            }
                            
                            if let subscription = authManager.currentUser?.subscription,
                               subscription.plan != .free {
                                HStack {
                                    Text("Status")
                                    Spacer()
                                    StatusBadge(status: subscription.status)
                                }
                            }
                            
                            NavigationLink(destination: SubscriptionView()) {
                                Text("Manage Subscription")
                            }
                        }
                        .listRowBackground(Color.lhCardBackground)
                        
                        Section("Settings") {
                            NavigationLink(destination: Text("Playback Settings")) {
                                Label("Playback", systemImage: "play.circle")
                            }
                            
                            NavigationLink(destination: Text("Download Settings")) {
                                Label("Downloads", systemImage: "arrow.down.circle")
                            }
                            
                            NavigationLink(destination: Text("Notifications")) {
                                Label("Notifications", systemImage: "bell")
                            }
                        }
                        .listRowBackground(Color.lhCardBackground)
                        
                        Section("Support") {
                            NavigationLink(destination: Text("Help Center")) {
                                Label("Help Center", systemImage: "questionmark.circle")
                            }
                            
                            NavigationLink(destination: Text("Privacy Policy")) {
                                Label("Privacy Policy", systemImage: "hand.raised")
                            }
                            
                            NavigationLink(destination: Text("Terms of Service")) {
                                Label("Terms of Service", systemImage: "doc.text")
                            }
                        }
                        .listRowBackground(Color.lhCardBackground)
                        
                        Section {
                            Button(action: { showLogoutAlert = true }) {
                                HStack {
                                    Spacer()
                                    Text("Sign Out")
                                        .foregroundColor(.lhRed)
                                    Spacer()
                                }
                            }
                        }
                        .listRowBackground(Color.lhCardBackground)
                    }
                    .scrollContentBackground(.hidden)
                } else {
                    LoginView()
                }
            }
            .background(Color.lhBackground)
            .navigationTitle("Account")
            .alert("Sign Out", isPresented: $showLogoutAlert) {
                Button("Cancel", role: .cancel) {}
                Button("Sign Out", role: .destructive) {
                    authManager.logout()
                }
            } message: {
                Text("Are you sure you want to sign out?")
            }
        }
    }
}

struct StatusBadge: View {
    let status: SubscriptionStatus
    
    var color: Color {
        switch status {
        case .active: return .green
        case .expired: return .red
        case .cancelled: return .orange
        case .pending: return .yellow
        case .inactive: return .gray
        case .paused: return .blue
        case .pastDue: return .red
        }
    }
    
    var body: some View {
        Text(status.rawValue.capitalized)
            .font(.caption)
            .fontWeight(.medium)
            .foregroundColor(color)
            .padding(.horizontal, 8)
            .padding(.vertical, 4)
            .background(color.opacity(0.2))
            .cornerRadius(4)
    }
}

struct SubscriptionView: View {
    var body: some View {
        ScrollView {
            VStack(spacing: 20) {
                Text("Choose Your Plan")
                    .font(.title)
                    .fontWeight(.bold)
                    .foregroundColor(.white)
                
                SubscriptionPlanCard(
                    name: "Monthly",
                    price: "$4.99",
                    period: "per month",
                    features: ["Unlimited streaming", "HD quality", "Cancel anytime"]
                )
                
                SubscriptionPlanCard(
                    name: "Yearly",
                    price: "$39.99",
                    period: "per year",
                    features: ["Unlimited streaming", "HD quality", "Save 33%", "Cancel anytime"],
                    isPopular: true
                )
                
                SubscriptionPlanCard(
                    name: "Lifetime",
                    price: "$99.99",
                    period: "one-time",
                    features: ["Unlimited streaming", "HD quality", "Forever access", "Support the archive"]
                )
            }
            .padding()
        }
        .background(Color.lhBackground)
        .navigationTitle("Subscription")
    }
}

struct SubscriptionPlanCard: View {
    let name: String
    let price: String
    let period: String
    let features: [String]
    var isPopular: Bool = false
    
    var body: some View {
        VStack(spacing: 16) {
            if isPopular {
                Text("MOST POPULAR")
                    .font(.caption)
                    .fontWeight(.bold)
                    .foregroundColor(.black)
                    .padding(.horizontal, 12)
                    .padding(.vertical, 4)
                    .background(Color.yellow)
                    .cornerRadius(4)
            }
            
            Text(name)
                .font(.title2)
                .fontWeight(.bold)
                .foregroundColor(.white)
            
            HStack(alignment: .firstTextBaseline, spacing: 4) {
                Text(price)
                    .font(.system(size: 36, weight: .bold))
                    .foregroundColor(.white)
                Text(period)
                    .foregroundColor(.gray)
            }
            
            VStack(alignment: .leading, spacing: 8) {
                ForEach(features, id: \.self) { feature in
                    HStack(spacing: 8) {
                        Image(systemName: "checkmark")
                            .foregroundColor(.green)
                        Text(feature)
                            .foregroundColor(.white)
                    }
                }
            }
            
            Button(action: {}) {
                Text("Subscribe")
                    .font(.headline)
                    .foregroundColor(.white)
                    .frame(maxWidth: .infinity)
                    .padding(.vertical, 14)
                    .background(Color.lhRed)
                    .cornerRadius(4)
            }
        }
        .padding(20)
        .background(Color.lhCardBackground)
        .cornerRadius(12)
        .overlay(
            RoundedRectangle(cornerRadius: 12)
                .stroke(isPopular ? Color.yellow : Color.clear, lineWidth: 2)
        )
    }
}

#Preview {
    AccountView()
        .environmentObject(AuthManager())
        .preferredColorScheme(.dark)
}
