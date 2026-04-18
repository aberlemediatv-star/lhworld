import SwiftUI

struct LoginView: View {
    @EnvironmentObject var authManager: AuthManager
    @Environment(\.dismiss) private var dismiss
    
    @State private var isLoginMode = true
    @State private var email = ""
    @State private var password = ""
    @State private var displayName = ""
    @State private var showPassword = false
    
    var body: some View {
        ScrollView {
            VStack(spacing: 32) {
                // Logo
                VStack(spacing: 8) {
                    Image(systemName: "film.stack")
                        .font(.system(size: 60))
                        .foregroundColor(.lhRed)
                    
                    Text("LH World")
                        .font(.title)
                        .fontWeight(.bold)
                        .foregroundColor(.white)
                }
                .padding(.top, 40)
                
                // Toggle
                Picker("Mode", selection: $isLoginMode) {
                    Text("Sign In").tag(true)
                    Text("Sign Up").tag(false)
                }
                .pickerStyle(.segmented)
                .padding(.horizontal, 40)
                
                // Form
                VStack(spacing: 16) {
                    if !isLoginMode {
                        TextField("Display Name", text: $displayName)
                            .textFieldStyle(LHTextFieldStyle())
                            .textContentType(.name)
                            .autocapitalization(.words)
                    }
                    
                    TextField("Email", text: $email)
                        .textFieldStyle(LHTextFieldStyle())
                        .textContentType(.emailAddress)
                        .keyboardType(.emailAddress)
                        .autocapitalization(.none)
                    
                    HStack {
                        if showPassword {
                            TextField("Password", text: $password)
                        } else {
                            SecureField("Password", text: $password)
                        }
                        
                        Button(action: { showPassword.toggle() }) {
                            Image(systemName: showPassword ? "eye.slash" : "eye")
                                .foregroundColor(.gray)
                        }
                    }
                    .textFieldStyle(LHTextFieldStyle())
                    .textContentType(isLoginMode ? .password : .newPassword)
                }
                .padding(.horizontal, 24)
                
                // Error Message
                if let error = authManager.error {
                    Text(error)
                        .font(.caption)
                        .foregroundColor(.red)
                        .multilineTextAlignment(.center)
                        .padding(.horizontal)
                }
                
                // Submit Button
                Button(action: submit) {
                    Group {
                        if authManager.isLoading {
                            ProgressView()
                                .progressViewStyle(CircularProgressViewStyle(tint: .white))
                        } else {
                            Text(isLoginMode ? "Sign In" : "Create Account")
                                .fontWeight(.semibold)
                        }
                    }
                    .frame(maxWidth: .infinity)
                    .padding(.vertical, 16)
                    .background(isFormValid ? Color.lhRed : Color.gray)
                    .foregroundColor(.white)
                    .cornerRadius(4)
                }
                .disabled(!isFormValid || authManager.isLoading)
                .padding(.horizontal, 24)
                
                // Forgot Password (Login only)
                if isLoginMode {
                    Button(action: {}) {
                        Text("Forgot Password?")
                            .font(.subheadline)
                            .foregroundColor(.gray)
                    }
                }
                
                Spacer()
                
                // Terms
                Text("By continuing, you agree to our Terms of Service and Privacy Policy.")
                    .font(.caption)
                    .foregroundColor(.gray)
                    .multilineTextAlignment(.center)
                    .padding(.horizontal, 40)
                    .padding(.bottom, 20)
            }
        }
        .background(Color.lhBackground)
        .navigationBarTitleDisplayMode(.inline)
    }
    
    private var isFormValid: Bool {
        if isLoginMode {
            return !email.isEmpty && !password.isEmpty
        } else {
            return !email.isEmpty && !password.isEmpty && !displayName.isEmpty && password.count >= 8
        }
    }
    
    private func submit() {
        Task {
            let success: Bool
            if isLoginMode {
                success = await authManager.login(email: email, password: password)
            } else {
                success = await authManager.register(email: email, password: password, displayName: displayName)
            }
            
            if success {
                dismiss()
            }
        }
    }
}

struct LHTextFieldStyle: TextFieldStyle {
    func _body(configuration: TextField<Self._Label>) -> some View {
        configuration
            .padding()
            .background(Color.lhCardBackground)
            .foregroundColor(.white)
            .cornerRadius(4)
    }
}

#Preview {
    NavigationStack {
        LoginView()
            .environmentObject(AuthManager())
    }
    .preferredColorScheme(.dark)
}
