import SwiftUI

@main
struct LHStreamingApp: App {
    @StateObject private var authManager = AuthManager()
    
    var body: some Scene {
        WindowGroup {
            ContentView()
                .environmentObject(authManager)
                .environmentObject(APIClient.shared)
                .preferredColorScheme(.dark)
        }
    }
}
