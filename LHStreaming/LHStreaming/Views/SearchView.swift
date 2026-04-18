import SwiftUI

struct SearchView: View {
    @EnvironmentObject var apiClient: APIClient
    @State private var searchText = ""
    @State private var searchResults: [Video] = []
    @State private var genres: [Genre] = []
    @State private var isSearching = false
    @State private var selectedVideo: Video?
    @State private var searchTask: Task<Void, Never>?
    
    var body: some View {
        NavigationStack {
            ScrollView {
                VStack(alignment: .leading, spacing: 20) {
                    if !searchText.isEmpty {
                        if isSearching {
                            ProgressView()
                                .frame(maxWidth: .infinity, minHeight: 200)
                        } else if searchResults.isEmpty {
                            VStack(spacing: 12) {
                                Image(systemName: "magnifyingglass")
                                    .font(.system(size: 50))
                                    .foregroundColor(.gray)
                                Text("No results for \"\(searchText)\"")
                                    .foregroundColor(.gray)
                            }
                            .frame(maxWidth: .infinity, minHeight: 200)
                        } else {
                            LazyVGrid(columns: [
                                GridItem(.flexible()),
                                GridItem(.flexible()),
                                GridItem(.flexible())
                            ], spacing: 12) {
                                ForEach(searchResults) { video in
                                    SearchResultCard(video: video)
                                        .onTapGesture {
                                            selectedVideo = video
                                        }
                                }
                            }
                            .padding(.horizontal, 16)
                        }
                    } else {
                        Text("Browse by Genre")
                            .font(.title2)
                            .fontWeight(.semibold)
                            .foregroundColor(.white)
                            .padding(.horizontal, 16)
                        
                        LazyVGrid(columns: [
                            GridItem(.flexible()),
                            GridItem(.flexible())
                        ], spacing: 12) {
                            ForEach(genres) { genre in
                                GenreCard(genre: genre)
                            }
                        }
                        .padding(.horizontal, 16)
                    }
                }
                .padding(.top, 16)
                .padding(.bottom, 100)
            }
            .background(Color.lhBackground)
            .navigationTitle("Search")
            .searchable(text: $searchText, prompt: "Search videos...")
            .onChange(of: searchText) { _, newValue in
                performSearch(query: newValue)
            }
            .task {
                await loadGenres()
            }
            .navigationDestination(item: $selectedVideo) { video in
                VideoDetailView(video: video)
            }
            .navigationDestination(for: Genre.self) { genre in
                GenreVideosView(genre: genre)
            }
        }
    }
    
    private func performSearch(query: String) {
        searchTask?.cancel()
        
        guard !query.isEmpty else {
            searchResults = []
            isSearching = false
            return
        }
        
        isSearching = true
        searchTask = Task {
            do {
                try await Task.sleep(nanoseconds: 300_000_000)
                guard !Task.isCancelled else { return }
                let results = try await apiClient.searchVideos(query: query)
                guard !Task.isCancelled else { return }
                searchResults = results
            } catch is CancellationError {
                return
            } catch {
                print("Search error: \(error)")
            }
            if !Task.isCancelled {
                isSearching = false
            }
        }
    }
    
    private func loadGenres() async {
        do {
            genres = try await apiClient.fetchGenres()
        } catch {
            print("Error loading genres: \(error)")
        }
    }
}

struct SearchResultCard: View {
    let video: Video
    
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

struct GenreCard: View {
    let genre: Genre
    
    private let colors: [Color] = [
        .red, .blue, .green, .orange, .purple, .pink, .teal, .indigo
    ]
    
    var body: some View {
        NavigationLink(value: genre) {
            ZStack {
                RoundedRectangle(cornerRadius: 8)
                    .fill(colors[abs(genre.id) % colors.count].gradient)
                    .frame(height: 80)
                
                Text(genre.name)
                    .font(.headline)
                    .fontWeight(.bold)
                    .foregroundColor(.white)
            }
        }
    }
}

struct GenreVideosView: View {
    let genre: Genre
    @EnvironmentObject var apiClient: APIClient
    @State private var videos: [Video] = []
    @State private var isLoading = true
    @State private var selectedVideo: Video?
    
    var body: some View {
        ScrollView {
            if isLoading {
                ProgressView()
                    .frame(maxWidth: .infinity, minHeight: 200)
            } else if videos.isEmpty {
                VStack(spacing: 12) {
                    Image(systemName: "film")
                        .font(.system(size: 50))
                        .foregroundColor(.gray)
                    Text("No videos in this genre")
                        .foregroundColor(.gray)
                }
                .frame(maxWidth: .infinity, minHeight: 200)
            } else {
                LazyVGrid(columns: [
                    GridItem(.flexible()),
                    GridItem(.flexible()),
                    GridItem(.flexible())
                ], spacing: 12) {
                    ForEach(videos) { video in
                        SearchResultCard(video: video)
                            .onTapGesture {
                                selectedVideo = video
                            }
                    }
                }
                .padding(16)
            }
        }
        .background(Color.lhBackground)
        .navigationTitle(genre.name)
        .task {
            await loadVideos()
        }
        .navigationDestination(item: $selectedVideo) { video in
            VideoDetailView(video: video)
        }
    }
    
    private func loadVideos() async {
        isLoading = true
        defer { isLoading = false }
        do {
            videos = try await apiClient.fetchVideos(genre: genre.slug, perPage: 30)
        } catch {
            print("Error loading genre videos: \(error)")
        }
    }
}

#Preview {
    SearchView()
        .environmentObject(APIClient())
        .preferredColorScheme(.dark)
}
