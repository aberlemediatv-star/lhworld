import SwiftUI

struct HomeView: View {
    @EnvironmentObject var apiClient: APIClient
    @State private var featuredVideo: Video?
    @State private var videoRows: [VideoRow] = []
    @State private var isLoading = true
    @State private var selectedVideo: Video?
    
    var body: some View {
        NavigationStack {
            ScrollView {
                VStack(spacing: 0) {
                    if let featured = featuredVideo {
                        HeroView(
                            video: featured,
                            onPlay: { playVideo(featured) },
                            onMoreInfo: { selectedVideo = featured }
                        )
                    }
                    
                    LazyVStack(spacing: 24) {
                        ForEach(videoRows) { row in
                            VideoRowView(row: row, onSelect: { video in
                                selectedVideo = video
                            })
                        }
                    }
                    .padding(.top, 20)
                    .padding(.bottom, 100)
                }
            }
            .background(Color.lhBackground)
            .ignoresSafeArea(edges: .top)
            .refreshable {
                await loadContent()
            }
            .task {
                await loadContent()
            }
            .navigationDestination(item: $selectedVideo) { video in
                VideoDetailView(video: video)
            }
        }
    }
    
    private func loadContent() async {
        isLoading = true
        defer { isLoading = false }
        
        do {
            async let featuredTask = apiClient.fetchFeaturedVideos()
            async let genresTask = apiClient.fetchGenres()
            async let allVideosTask = apiClient.fetchVideos(perPage: 10)
            
            let featured = try await featuredTask
            let genres = try await genresTask
            let allVideos = try await allVideosTask
            
            featuredVideo = featured.first
            
            var rows: [VideoRow] = []
            
            if !allVideos.isEmpty {
                rows.append(VideoRow(title: "Popular on LH World", videos: allVideos))
            }
            
            for genre in genres.prefix(5) {
                let videos = try await apiClient.fetchVideos(genre: genre.slug, perPage: 10)
                if !videos.isEmpty {
                    rows.append(VideoRow(title: genre.name, videos: videos))
                }
            }
            
            videoRows = rows
        } catch {
            print("Error loading content: \(error)")
        }
    }
    
    private func playVideo(_ video: Video) {
        selectedVideo = video
    }
}

struct HeroView: View {
    let video: Video
    let onPlay: () -> Void
    let onMoreInfo: () -> Void
    
    var body: some View {
        ZStack(alignment: .bottomLeading) {
            AsyncImage(url: URL(string: video.thumbnail ?? "")) { image in
                image
                    .resizable()
                    .aspectRatio(contentMode: .fill)
            } placeholder: {
                Rectangle()
                    .fill(Color.lhCardBackground)
            }
            .frame(height: 500)
            .clipped()
            
            LinearGradient.lhBottomGradient
            
            VStack(alignment: .leading, spacing: 12) {
                Text(video.title)
                    .font(.system(size: 32, weight: .bold))
                    .foregroundColor(.white)
                    .shadow(radius: 4)
                
                if !video.description.isEmpty {
                    Text(video.description)
                        .font(.subheadline)
                        .foregroundColor(.gray)
                        .lineLimit(2)
                        .frame(maxWidth: 300)
                }
                
                HStack(spacing: 12) {
                    Button(action: onPlay) {
                        HStack(spacing: 6) {
                            Image(systemName: "play.fill")
                            Text("Play")
                        }
                        .font(.headline)
                        .foregroundColor(.black)
                        .padding(.horizontal, 24)
                        .padding(.vertical, 12)
                        .background(Color.white)
                        .cornerRadius(4)
                    }
                    
                    Button(action: onMoreInfo) {
                        HStack(spacing: 6) {
                            Image(systemName: "info.circle")
                            Text("More Info")
                        }
                        .font(.headline)
                        .foregroundColor(.white)
                        .padding(.horizontal, 24)
                        .padding(.vertical, 12)
                        .background(Color.lhGray.opacity(0.7))
                        .cornerRadius(4)
                    }
                }
            }
            .padding(.horizontal, 20)
            .padding(.bottom, 40)
        }
    }
}

struct VideoRowView: View {
    let row: VideoRow
    let onSelect: (Video) -> Void
    
    var body: some View {
        VStack(alignment: .leading, spacing: 12) {
            Text(row.title)
                .font(.title3)
                .fontWeight(.semibold)
                .foregroundColor(.white)
                .padding(.horizontal, 16)
            
            ScrollView(.horizontal, showsIndicators: false) {
                LazyHStack(spacing: 8) {
                    ForEach(row.videos) { video in
                        VideoCard(video: video)
                            .onTapGesture {
                                onSelect(video)
                            }
                    }
                }
                .padding(.horizontal, 16)
            }
        }
    }
}

struct VideoCard: View {
    let video: Video
    @State private var isHovered = false
    
    var body: some View {
        VStack(alignment: .leading, spacing: 4) {
            AsyncImage(url: URL(string: video.thumbnail ?? "")) { image in
                image
                    .resizable()
                    .aspectRatio(contentMode: .fill)
            } placeholder: {
                Rectangle()
                    .fill(Color.lhCardBackground)
                    .overlay {
                        Image(systemName: "film")
                            .font(.largeTitle)
                            .foregroundColor(.gray)
                    }
            }
            .frame(width: 150, height: 85)
            .cornerRadius(4)
            .clipped()
            .scaleEffect(isHovered ? 1.05 : 1.0)
            .animation(.easeInOut(duration: 0.2), value: isHovered)
            
            Text(video.title)
                .font(.caption)
                .foregroundColor(.white)
                .lineLimit(1)
                .frame(width: 150, alignment: .leading)
        }
    }
}

#Preview {
    HomeView()
        .environmentObject(APIClient())
        .preferredColorScheme(.dark)
}
