import SwiftUI

struct VideoDetailView: View {
    let video: Video
    @EnvironmentObject var authManager: AuthManager
    @EnvironmentObject var apiClient: APIClient
    @State private var showPlayer = false
    @State private var isFavorite = false
    @State private var relatedVideos: [Video] = []
    
    var body: some View {
        ScrollView {
            VStack(spacing: 0) {
                ZStack(alignment: .center) {
                    AsyncImage(url: URL(string: video.thumbnail ?? "")) { image in
                        image
                            .resizable()
                            .aspectRatio(contentMode: .fill)
                    } placeholder: {
                        Rectangle()
                            .fill(Color.lhCardBackground)
                    }
                    .frame(height: 220)
                    .clipped()
                    
                    Button(action: { showPlayer = true }) {
                        Circle()
                            .fill(Color.black.opacity(0.6))
                            .frame(width: 70, height: 70)
                            .overlay {
                                Image(systemName: "play.fill")
                                    .font(.title)
                                    .foregroundColor(.white)
                                    .offset(x: 3)
                            }
                    }
                    
                    LinearGradient.lhBottomGradient
                }
                
                VStack(alignment: .leading, spacing: 16) {
                    Text(video.title)
                        .font(.title)
                        .fontWeight(.bold)
                        .foregroundColor(.white)
                    
                    HStack(spacing: 12) {
                        if let year = video.year {
                            Text(String(year))
                                .foregroundColor(.gray)
                        }
                        
                        if !video.formattedDuration.isEmpty {
                            Text(video.formattedDuration)
                                .foregroundColor(.gray)
                        }
                        
                        if video.isFree {
                            Text("FREE")
                                .font(.caption)
                                .fontWeight(.semibold)
                                .foregroundColor(.black)
                                .padding(.horizontal, 8)
                                .padding(.vertical, 2)
                                .background(Color.green)
                                .cornerRadius(4)
                        }
                    }
                    .font(.subheadline)
                    
                    HStack(spacing: 20) {
                        Button(action: { showPlayer = true }) {
                            HStack(spacing: 8) {
                                Image(systemName: "play.fill")
                                Text("Play")
                            }
                            .font(.headline)
                            .foregroundColor(.black)
                            .frame(maxWidth: .infinity)
                            .padding(.vertical, 14)
                            .background(Color.white)
                            .cornerRadius(4)
                        }
                        
                        VStack(spacing: 4) {
                            Button(action: toggleFavorite) {
                                Image(systemName: isFavorite ? "checkmark" : "plus")
                                    .font(.title2)
                                    .foregroundColor(.white)
                            }
                            Text("My List")
                                .font(.caption)
                                .foregroundColor(.gray)
                        }
                        .frame(width: 60)
                    }
                    
                    if !video.description.isEmpty {
                        Text(video.description)
                            .font(.body)
                            .foregroundColor(.white.opacity(0.9))
                            .lineSpacing(4)
                    }
                    
                    if !video.genres.isEmpty {
                        HStack {
                            Text("Genres:")
                                .foregroundColor(.gray)
                            Text(video.genres.map { $0.name }.joined(separator: ", "))
                                .foregroundColor(.white)
                        }
                        .font(.subheadline)
                    }
                    
                    if !relatedVideos.isEmpty {
                        VStack(alignment: .leading, spacing: 12) {
                            Text("More Like This")
                                .font(.title3)
                                .fontWeight(.semibold)
                                .foregroundColor(.white)
                            
                            LazyVGrid(columns: [
                                GridItem(.flexible()),
                                GridItem(.flexible()),
                                GridItem(.flexible())
                            ], spacing: 8) {
                                ForEach(relatedVideos.prefix(6)) { relatedVideo in
                                    NavigationLink(value: relatedVideo) {
                                        RelatedVideoCard(video: relatedVideo)
                                    }
                                }
                            }
                        }
                        .padding(.top, 20)
                    }
                }
                .padding(16)
            }
        }
        .background(Color.lhBackground)
        .navigationBarTitleDisplayMode(.inline)
        .fullScreenCover(isPresented: $showPlayer) {
            VideoPlayerView(video: video)
        }
        .task {
            await loadRelatedVideos()
            checkFavoriteStatus()
        }
    }
    
    private func loadRelatedVideos() async {
        guard let firstGenre = video.genres.first else { return }
        do {
            let videos = try await apiClient.fetchVideos(genre: firstGenre.slug, perPage: 6)
            relatedVideos = videos.filter { $0.id != video.id }
        } catch {
            print("Error loading related videos: \(error)")
        }
    }
    
    private func checkFavoriteStatus() {
        isFavorite = authManager.currentUser?.favorites.contains(video.id) ?? false
    }
    
    private func toggleFavorite() {
        Task {
            do {
                if isFavorite {
                    try await apiClient.removeFavorite(videoId: video.id)
                } else {
                    try await apiClient.addFavorite(videoId: video.id)
                }
                isFavorite.toggle()
            } catch {
                print("Error toggling favorite: \(error)")
            }
        }
    }
}

struct RelatedVideoCard: View {
    let video: Video
    
    var body: some View {
        AsyncImage(url: URL(string: video.thumbnail ?? "")) { image in
            image
                .resizable()
                .aspectRatio(contentMode: .fill)
        } placeholder: {
            Rectangle()
                .fill(Color.lhCardBackground)
        }
        .frame(height: 70)
        .cornerRadius(4)
        .clipped()
    }
}

#Preview {
    NavigationStack {
        VideoDetailView(video: Video(
            id: 1,
            title: "Men O' War",
            slug: "men-o-war",
            description: "Stan and Ollie are sailors on shore leave who meet two young ladies in a park.",
            thumbnail: nil,
            duration: 1200,
            year: 1929,
            genres: [Genre(id: 1, name: "Comedy", slug: "comedy", count: 10)],
            sources: [],
            isFree: true,
            videoType: .short
        ))
        .environmentObject(AuthManager())
        .environmentObject(APIClient())
    }
    .preferredColorScheme(.dark)
}
