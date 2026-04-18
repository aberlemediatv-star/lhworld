import Foundation
import SwiftUI

@MainActor
class AuthManager: ObservableObject {
    @Published var currentUser: User?
    @Published var isAuthenticated = false
    @Published var isLoading = false
    @Published var error: String?
    
    private let tokenKey = "lh_auth_token"
    private let userKey = "lh_current_user"
    
    private var apiClient: APIClient { APIClient.shared }
    
    init() {
        loadStoredAuth()
    }
    
    var token: String? {
        UserDefaults.standard.string(forKey: tokenKey)
    }
    
    func login(email: String, password: String) async -> Bool {
        isLoading = true
        error = nil
        defer { isLoading = false }
        
        do {
            let response = try await apiClient.login(email: email, password: password)
            saveAuth(token: response.token, user: response.user)
            return true
        } catch {
            self.error = error.localizedDescription
            return false
        }
    }
    
    func register(email: String, password: String, displayName: String) async -> Bool {
        isLoading = true
        error = nil
        defer { isLoading = false }
        
        do {
            let response = try await apiClient.register(
                email: email,
                password: password,
                displayName: displayName
            )
            saveAuth(token: response.token, user: response.user)
            return true
        } catch {
            self.error = error.localizedDescription
            return false
        }
    }
    
    func logout() {
        UserDefaults.standard.removeObject(forKey: tokenKey)
        UserDefaults.standard.removeObject(forKey: userKey)
        currentUser = nil
        isAuthenticated = false
        apiClient.setAuthToken(nil)
    }
    
    func refreshUser() async {
        guard isAuthenticated else { return }
        
        do {
            let user = try await apiClient.fetchCurrentUser()
            currentUser = user
            saveUser(user)
        } catch {
            if case APIError.unauthorized = error {
                logout()
            }
        }
    }
    
    private func saveAuth(token: String, user: User) {
        UserDefaults.standard.set(token, forKey: tokenKey)
        saveUser(user)
        apiClient.setAuthToken(token)
        currentUser = user
        isAuthenticated = true
    }
    
    private func saveUser(_ user: User) {
        if let data = try? JSONEncoder().encode(user) {
            UserDefaults.standard.set(data, forKey: userKey)
        }
    }
    
    private func loadStoredAuth() {
        guard let token = UserDefaults.standard.string(forKey: tokenKey),
              let userData = UserDefaults.standard.data(forKey: userKey),
              let user = try? JSONDecoder().decode(User.self, from: userData) else {
            return
        }
        
        apiClient.setAuthToken(token)
        currentUser = user
        isAuthenticated = true
    }
}
