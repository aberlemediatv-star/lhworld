import SwiftUI

struct FavoritesView: View {
    @EnvironmentObject var authManager: AuthManager
    @EnvironmentObject var apiClient: APIClient
    @State private var favorites: [Video] = []
    @State private var isLoading = true
    @State private var selectedVideo: Video?
    
    var body: some View {
        NavigationStack {
            Group {
                if !authManager.isAuthenticated {
                    // Not logged in
                    VStack(spacing: 20) {
                        Image(systemName: "heart.slash")
                            .font(.system(size: 60))
                            .foregroundColor(.gray)
                        
                        Text("Sign in to see your list")
                            .font(.title2)
                            .foregroundColor(.white)
                        
                        Text("Save videos to watch later")
                            .foregroundColor(.gray)
                        
                        NavigationLink(destination: LoginView()) {
                            Text("Sign In")
                                .font(.headline)
                                .foregroundColor(.white)
                                .padding(.horizontal, 40)
                                .padding(.vertical, 14)
                                .background(Color.lhRed)
                                .cornerRadius(4)
                        }
                    }
                    .frame(maxWidth: .infinity, maxHeight: .infinity)
                } else if isLoading {
                    ProgressView()
                        .frame(maxWidth: .infinity, maxHeight: .infinity)
                } else if favorites.isEmpty {
                    // Empty state
                    VStack(spacing: 16) {
                        Image(systemName: "plus.circle")
                            .font(.system(size: 60))
                            .foregroundColor(.gray)
                        
                        Text("Your list is empty")
                            .font(.title2)
                            .foregroundColor(.white)
                        
                        Text("Add videos to your list by tapping the + button")
                            .foregroundColor(.gray)
                            .multilineTextAlignment(.center)
                    }
                    .padding()
                    .frame(maxWidth: .infinity, maxHeight: .infinity)
                } else {
                    // Favorites Grid
                    ScrollView {
                        LazyVGrid(columns: [
                            GridItem(.flexible()),
                            GridItem(.flexible()),
                            GridItem(.flexible())
                        ], spacing: 12) {
                            ForEach(favorites) { video in
                                FavoriteCard(video: video)
                                    .onTapGesture {
                                        selectedVideo = video
                                    }
                            }
                        }
                        .padding(16)
                    }
                }
            }
            .background(Color.lhBackground)
            .navigationTitle("My List")
            .refreshable {
                await loadFavorites()
            }
            .task {
                await loadFavorites()
            }
            .navigationDestination(item: $selectedVideo) { video in
                VideoDetailView(video: video)
            }
        }
    }
    
    private func loadFavorites() async {
        guard authManager.isAuthenticated else {
            isLoading = false
            return
        }
        
        isLoading = true
        do {
            favorites = try await apiClient.fetchFavorites()
        } catch {
            print("Error loading favorites: \(error)")
        }
        isLoading = false
    }
}

struct FavoriteCard: View {
    let video: Video
    
    var body: some View {
        VStack(alignment: .leading, spacing: 6) {
            AsyncImage(url: URL(string: video.thumbnail ?? "")) { image in
                image
                    .resizable()
                    .aspectRatio(contentMode: .fill)
            } placeholder: {
                Rectangle()
                    .fill(Color.lhCardBackground)
                    .overlay {
                        Image(systemName: "film")
                            .foregroundColor(.gray)
                    }
            }
            .frame(height: 70)
            .cornerRadius(4)
            .clipped()
            
            Text(video.title)
                .font(.caption)
                .foregroundColor(.white)
                .lineLimit(2)
        }
    }
}

#Preview {
    FavoritesView()
        .environmentObject(AuthManager())
        .environmentObject(APIClient())
        .preferredColorScheme(.dark)
}
